<?php
require 'otp_lib.php';

if (isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

$errors = [];
$f = ['full_name' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    rate_limit('register', client_ip(), 10, 3600);
    $f['full_name'] = trim($_POST['full_name'] ?? '');
    $f['email']     = strtolower(trim($_POST['email'] ?? ''));
    $f['phone']     = preg_replace('/\s+/', '', $_POST['phone'] ?? '');
    $pass    = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    if ($f['full_name'] === '' || strlen($f['full_name']) < 2 || strlen($f['full_name']) > 100) $errors[] = 'Please enter your full name (up to 100 characters).';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL))        $errors[] = 'Please enter a valid email address.';
    if (!valid_phone($f['phone']))                              $errors[] = 'Enter a valid 11-digit mobile number (e.g. 01712345678).';
    if (strlen($pass) > 72)                                     $errors[] = 'Please use a password of 72 characters or fewer.';
    if (in_array(false, password_checks($pass), true))          $errors[] = 'Your password must pass all 4 rules of the security meter.';
    if ($pass !== $confirm)                                     $errors[] = 'The two passwords do not match.';

    $existing = null;
    if (!$errors) {
        $st = $pdo->prepare("SELECT id, user_type, email_verified, phone_verified FROM users WHERE email = ?");
        $st->execute([$f['email']]);
        $existing = $st->fetch() ?: null;

        // only a never-verified customer sign-up may be restarted; anything else is a real account
        if ($existing && ($existing['email_verified'] || $existing['phone_verified']
                || strtolower(trim((string)$existing['user_type'])) === 'admin')) {
            $errors[] = 'This email is already registered. Please log in.';
        }

        $st = $pdo->prepare("SELECT id FROM users WHERE phone = ? AND id <> ?");
        $st->execute([$f['phone'], $existing['id'] ?? 0]);
        if ($st->fetch()) $errors[] = 'This mobile number is already used by another account.';
    }

    if (!$errors) {
        $hash = password_hash($pass, PASSWORD_DEFAULT);

        if ($existing) {   // registered before but never finished verifying -> update and continue
            $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, password = ?, email_verified = 0, phone_verified = 0 WHERE id = ?")
                ->execute([$f['full_name'], $f['phone'], $hash, $existing['id']]);
            $uid = (int)$existing['id'];
        } else {
            $pdo->prepare("INSERT INTO users (full_name, email, password, user_type, phone, email_verified, phone_verified)
                           VALUES (?, ?, ?, 'user', ?, 0, 0)")
                ->execute([$f['full_name'], $f['email'], $hash, $f['phone']]);
            $uid = (int)$pdo->lastInsertId();
        }

        session_regenerate_id(true);
        start_verification($uid, $hash);
        rate_limit('otp-send-address', $f['email'], 5, 3600);
        remember_demo('email', issue_otp($pdo, $uid, 'email', $f['email']));
        if (phone_required()) remember_demo('phone', issue_otp($pdo, $uid, 'phone', $f['phone']));

        header('Location: verify.php');
        exit;
    }
}

auth_head('Register', 'Create Account', 'Sign up to start ordering fresh food'); ?>

  <?php foreach ($errors as $er): ?><div class="err"><i class="fa-solid fa-circle-exclamation"></i> <?= e($er) ?></div><?php endforeach; ?>

  <form method="POST" autocomplete="off">
    <?= csrf_field() ?>
    <div class="field"><i class="fa-solid fa-user icon"></i>
      <input type="text" name="full_name" placeholder="Full name" value="<?= e($f['full_name']) ?>" required></div>
    <div class="field"><i class="fa-solid fa-envelope icon"></i>
      <input type="email" name="email" placeholder="Email address" value="<?= e($f['email']) ?>" required></div>
    <div class="field"><i class="fa-solid fa-phone icon"></i>
      <input type="text" name="phone" placeholder="Mobile number (01XXXXXXXXX)" value="<?= e($f['phone']) ?>" required></div>
    <div class="field"><i class="fa-solid fa-lock icon"></i>
      <input type="password" name="password" id="password" placeholder="Password" required>
      <i class="fa-solid fa-eye toggle" id="eye1"></i></div>

    <div class="meter">
      <div class="meter-top"><span>SECURITY METER</span><b id="strengthLabel">EMPTY</b></div>
      <div class="segs" id="segs"><i></i><i></i><i></i><i></i></div>
      <ul class="criteria" id="criteria">
        <li><span class="tick">&#10003;</span><span>MIN 8 CHARACTERS</span></li>
        <li><span class="tick">&#10003;</span><span>UPPERCASE &amp; LOWERCASE</span></li>
        <li><span class="tick">&#10003;</span><span>NUMERIC DIGIT (0-9)</span></li>
        <li><span class="tick">&#10003;</span><span>SPECIAL SYMBOL (#$@!)</span></li>
      </ul>
    </div>

    <div class="field"><i class="fa-solid fa-lock icon"></i>
      <input type="password" name="confirm" id="confirm" placeholder="Confirm password" required></div>
    <div class="hint" id="matchHint">&nbsp;</div>

    <button type="submit" class="btn" id="submitBtn" disabled>Register &amp; Verify</button>
  </form>

  <div class="bottom">Already have an account? <a href="login.php">Login</a></div>

<script>
(function () {
  var pw = document.getElementById('password');
  var cf = document.getElementById('confirm');
  var segs = document.querySelectorAll('#segs i');
  var items = document.querySelectorAll('#criteria li');
  var label = document.getElementById('strengthLabel');
  var hint = document.getElementById('matchHint');
  var btn = document.getElementById('submitBtn');
  var levels = [
    { t: 'EMPTY',  c: '#cccccc' },
    { t: 'WEAK',   c: '#d93025' },
    { t: 'FAIR',   c: '#f57c00' },
    { t: 'GOOD',   c: '#e0a800' },
    { t: 'STRONG', c: '#1b9e47' }
  ];

  function checks(v) {
    return [
      v.length >= 8,
      /[A-Z]/.test(v) && /[a-z]/.test(v),
      /[0-9]/.test(v),
      /[^A-Za-z0-9]/.test(v)
    ];
  }

  function update() {
    var v = pw.value;
    var c = checks(v);
    var n = c.filter(Boolean).length;
    var lv = (v.length === 0) ? levels[0] : levels[Math.max(1, n)];

    label.textContent = lv.t;
    label.style.color = (v.length === 0) ? '#888' : lv.c;
    for (var i = 0; i < segs.length; i++) {
      var on = i < n;
      segs[i].style.background = on ? lv.c : '#dddddd';
      segs[i].style.opacity = on ? '1' : '0.5';
    }
    for (var j = 0; j < items.length; j++) {
      if (c[j]) items[j].classList.add('met'); else items[j].classList.remove('met');
    }

    var same = (cf.value.length > 0 && cf.value === v);
    if (cf.value.length === 0) { hint.innerHTML = '&nbsp;'; }
    else if (same) { hint.textContent = 'Passwords match'; hint.style.color = '#1b9e47'; }
    else { hint.textContent = 'Passwords do not match'; hint.style.color = '#d93025'; }

    btn.disabled = !(n === 4 && same);
  }

  pw.addEventListener('input', update);
  cf.addEventListener('input', update);

  document.getElementById('eye1').addEventListener('click', function () {
    var show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    cf.type = show ? 'text' : 'password';
    this.classList.toggle('fa-eye', !show);
    this.classList.toggle('fa-eye-slash', show);
  });

  update();
})();
</script>
<?php auth_foot();