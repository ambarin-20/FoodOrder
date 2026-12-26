<?php
require __DIR__ . '/admin_lib.php';

// Already logged in as admin in the separate admin session
if (!empty($_SESSION['user_id'])) {
    try {
        $chk = $pdo->prepare("SELECT user_type FROM users WHERE id = ? LIMIT 1");
        $chk->execute([(int)$_SESSION['user_id']]);
        if (strtolower(trim((string)$chk->fetchColumn())) === 'admin') {
            header('Location: index.php');
            exit;
        }
    } catch (Throwable $ex) {}
}

$err = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $err = 'Please enter both your email/phone and password.';
    } else {
        $who = client_ip() . '|' . strtolower($identifier);
        rate_limit('admin-ip', client_ip(), 20, 900);
        rate_limit('admin-account', $who, 5, 900);
        try {
            $cols = [];
            foreach ($pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cols[] = $row['Field'];
            }

            $where  = [];
            $params = [];
            foreach (['email', 'phone', 'username'] as $c) {
                if (in_array($c, $cols, true)) {
                    $where[]  = "`$c` = ?";
                    $params[] = $identifier;
                }
            }

            $pwdCol = in_array('password', $cols, true)
                ? 'password'
                : (in_array('password_hash', $cols, true) ? 'password_hash' : '');

            if (!$where || $pwdCol === '') {
                $err = 'Login configuration error: missing user columns.';
            } else {
                $st = $pdo->prepare('SELECT * FROM users WHERE (' . implode(' OR ', $where) . ') LIMIT 1');
                $st->execute($params);
                $user = $st->fetch(PDO::FETCH_ASSOC);

                $storedHash = $user ? (string)($user[$pwdCol] ?? '') : '';
                if (!$user || $storedHash === '' || !password_verify($password, $storedHash)) {
                    $err = 'Invalid email/phone or password.';
                } elseif (strtolower(trim((string)($user['user_type'] ?? ''))) !== 'admin') {
                    $err = 'Invalid email/phone or password.';
                } else {
                    session_regenerate_id(true);
                    unset($_SESSION['csrf']);
                    rate_clear('admin-account', $who);
                    $_SESSION['last_seen'] = time();
                    $_SESSION['user_id']   = (int)$user['id'];
                    $_SESSION['full_name'] = (string)($user['full_name'] ?? 'Admin');
                    header('Location: index.php');
                    exit;
                }
            }
        } catch (Throwable $ex) {
            $err = 'Could not sign in right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Login &middot; FoodOrder</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
  * { box-sizing: border-box; }
  body {
    margin: 0;
    min-height: 100vh;
    font-family: 'Poppins', 'Segoe UI', Arial, sans-serif;
    background: #0d0c0b;
    background-image: radial-gradient(rgba(255,255,255,.045) 1px, transparent 1px);
    background-size: 24px 24px;
    color: #f5f2ee;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
  }
  .card {
    width: 100%;
    max-width: 410px;
    background: #181513;
    border: 1px solid rgba(255,255,255,.10);
    border-radius: 20px;
    padding: 32px 28px;
    box-shadow: 0 28px 70px rgba(0,0,0,.55);
  }
  .logo {
    width: 48px; height: 48px;
    border-radius: 14px;
    background: linear-gradient(145deg, rgba(255,122,24,.28), rgba(255,61,0,.12));
    border: 1px solid rgba(255,122,24,.38);
    color: #ff6a00;
    display: flex; align-items: center; justify-content: center;
    font-size: 20px;
    margin-bottom: 16px;
  }
  h1 { margin: 0 0 4px; font-size: 22px; font-weight: 700; }
  .sub { margin: 0 0 22px; font-size: 13px; color: #988e86; }
  .err {
    margin-bottom: 16px;
    padding: 10px 13px;
    border-radius: 11px;
    background: rgba(244,63,94,.12);
    border: 1px solid rgba(244,63,94,.42);
    color: #fb7185;
    font-size: 13px;
    display: flex; align-items: center; gap: 8px;
  }
  label { display: block; font-size: 12.5px; font-weight: 500; color: #d3cbc4; margin: 12px 0 6px; }
  input {
    width: 100%;
    padding: 11px 13px;
    border-radius: 11px;
    border: 1px solid rgba(255,255,255,.12);
    background: #1e1a17;
    color: #f5f2ee;
    font-family: inherit;
    font-size: 13.5px;
    outline: none;
  }
  input:focus {
    border-color: rgba(255,122,24,.55);
    box-shadow: 0 0 0 3px rgba(255,106,0,.14);
  }
  .btn {
    width: 100%;
    margin-top: 20px;
    padding: 12px 16px;
    border: 0;
    border-radius: 11px;
    background: linear-gradient(135deg, #ff7a18, #ff3d00);
    color: #fff;
    font-family: inherit;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 8px 20px rgba(255,106,0,.3);
  }
  .btn:hover { filter: brightness(1.06); }
  .back {
    display: block;
    text-align: center;
    margin-top: 16px;
    font-size: 12.5px;
    color: #988e86;
    text-decoration: none;
  }
  .back:hover { color: #ff8c38; }
</style>
</head>
<body>
  <form method="POST" class="card" novalidate>
    <?= csrf_field() ?>
    <div class="logo"><i class="fa-solid fa-utensils"></i></div>
    <h1>FoodOrder Admin</h1>
    <p class="sub">Sign in separately — your customer tab will stay logged in.</p>

    <?php if ($err !== ''): ?>
      <div class="err"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($err) ?></span></div>
    <?php endif; ?>

    <label for="identifier">Email or Phone</label>
    <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="admin@example.com" required autofocus>

    <label for="password">Password</label>
    <input type="password" id="password" name="password" placeholder="••••••••" required>

    <button type="submit" class="btn"><i class="fa-solid fa-right-to-bracket"></i> Sign In to Admin</button>
    <a href="../index.php" class="back">&larr; Back to Storefront</a>
  </form>
</body>
</html>