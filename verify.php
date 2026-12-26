<?php
require 'otp_lib.php';

$uid = (int)($_SESSION['verify_user'] ?? 0);
if ($uid <= 0) { header('Location: login.php'); exit; }

$st = $pdo->prepare("SELECT id, full_name, email, phone, password, user_type, email_verified, phone_verified FROM users WHERE id = ?");
$st->execute([$uid]);
$user = $st->fetch();
if (!$user || !hash_equals((string)($_SESSION['verify_stamp'] ?? ''), hash('sha256', (string)$user['password']))) {
    unset($_SESSION['verify_user'], $_SESSION['verify_stamp'], $_SESSION['demo']);
    header('Location: login.php');
    exit;
}
$channels = phone_required() ? ['email', 'phone'] : ['email'];

$errors = ['email' => '', 'phone' => '', 'general' => ''];
$notes  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'verify') {
        rate_limit('otp-try', (string)$uid, 15, 3600);
        $typed = false;
        foreach ($channels as $ch) {
            if ($user[$ch . '_verified']) continue;
            $in = trim($_POST[$ch . '_code'] ?? '');
            if ($in === '') continue;
            $typed = true;
            [$ok, $m] = check_otp($pdo, $uid, $ch, $in);
            if ($ok) {
                $user[$ch . '_verified'] = 1;
                unset($_SESSION['demo'][$ch]);
                $notes[] = ucfirst($ch) . ' verified.';
            } else {
                $errors[$ch] = $m;
            }
        }
        if (!$typed) $errors['general'] = 'Please type the code(s) first.';

    } elseif ($action === 'resend_email' || $action === 'resend_phone') {
        $ch = substr($action, 7);
        if (in_array($ch, $channels, true) && !$user[$ch . '_verified']) {
            $wait = resend_wait($pdo, $uid, $ch);
            if ($wait > 0) {
                $errors[$ch] = 'Please wait ' . $wait . ' seconds before asking for a new code.';
            } else {
                rate_limit('otp-send', (string)$uid, 6, 3600);
                $dest = ($ch === 'email') ? $user['email'] : $user['phone'];
                remember_demo($ch, issue_otp($pdo, $uid, $ch, $dest));
                $notes[] = 'A new ' . $ch . ' code has been created.';
            }
        }
    }
}

// verified -> log the user in
if (is_verified($user)) {
    session_regenerate_id(true);
    unset($_SESSION['csrf'], $_SESSION['verify_stamp']);
    $_SESSION['user_id']   = $user['id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['user_type'] = $user['user_type'];
    unset($_SESSION['verify_user'], $_SESSION['demo']);
    header('Location: index.php');
    exit;
}

$demo = $_SESSION['demo'] ?? [];

auth_head('Verify', 'Verify your account', 'Codes expire in ' . OTP_MINUTES . ' minutes.'); ?>

  <?php foreach ($notes as $n): ?><div class="ok"><i class="fa-solid fa-circle-check"></i> <?= e($n) ?></div><?php endforeach; ?>
  <?php if ($errors['general']): ?><div class="err"><?= e($errors['general']) ?></div><?php endif; ?>

  <form method="POST" autocomplete="off">
    <input type="hidden" name="action" value="verify">
    <?= csrf_field() ?>

    <div class="chan">
      <h3><i class="fa-solid fa-envelope"></i> Email code</h3>
      <div class="to"><?= e($user['email']) ?></div>
      <?php if ($user['email_verified']): ?>
        <div class="done"><i class="fa-solid fa-circle-check"></i> Email verified</div>
      <?php else: ?>
        <?php if (isset($demo['email'])): ?>
          <div class="demo">TEST MODE: the email could not be sent (<?= e($demo['email']['why']) ?>).<br>Your email code is <b><?= e($demo['email']['code']) ?></b></div>
        <?php endif; ?>
        <?php if ($errors['email']): ?><div class="err"><?= e($errors['email']) ?></div><?php endif; ?>
        <?php if (!dev_mode()): ?><div class="hint">Check your inbox. No email? Press Resend.</div><?php endif; ?>
        <input type="text" name="email_code" maxlength="6" inputmode="numeric" placeholder="------">
      <?php endif; ?>
    </div>

    <?php if (phone_required()): ?>
    <div class="chan">
      <h3><i class="fa-solid fa-mobile-screen"></i> Phone code</h3>
      <div class="to"><?= e($user['phone']) ?></div>
      <?php if ($user['phone_verified']): ?>
        <div class="done"><i class="fa-solid fa-circle-check"></i> Phone verified</div>
      <?php else: ?>
        <?php if (isset($demo['phone'])): ?>
          <div class="demo">TEST MODE (real SMS is not connected yet).<br>Your phone code is <b><?= e($demo['phone']['code']) ?></b></div>
        <?php endif; ?>
        <?php if ($errors['phone']): ?><div class="err"><?= e($errors['phone']) ?></div><?php endif; ?>
        <input type="text" name="phone_code" maxlength="6" inputmode="numeric" placeholder="------">
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <button type="submit" class="btn">Verify</button>
  </form>

  <div class="row" style="margin-top:14px">
    <?php if (!$user['email_verified']): ?>
      <form method="POST"><input type="hidden" name="action" value="resend_email"><?= csrf_field() ?><button class="btn small ghost" type="submit">Resend email code</button></form>
    <?php endif; ?>
    <?php if (phone_required() && !$user['phone_verified']): ?>
      <form method="POST"><input type="hidden" name="action" value="resend_phone"><?= csrf_field() ?><button class="btn small ghost" type="submit">Resend phone code</button></form>
    <?php endif; ?>
  </div>

  <div class="bottom"><a href="login.php">Back to login</a></div>
<?php auth_foot();