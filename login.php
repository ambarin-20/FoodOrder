<?php
require 'otp_lib.php';

// Already logged in? Admin goes to Admin Panel, customer goes home
if (isset($_SESSION['user_id'])) {
    if (strtolower(trim((string)($_SESSION['user_type'] ?? ''))) === 'admin') {
        $target = is_file(__DIR__ . '/admin/index.php') ? 'admin/index.php' : 'admin/orders.php';
        header("Location: $target");
        exit;
    }
    header("Location: index.php");
    exit;
}

$error = "";
$email_value = "";

/* ========== LOGIN SYSTEM ========== */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email       = trim($_POST['email'] ?? '');
    $password    = $_POST['password'] ?? '';
    $email_value = $email;

    // Rate limits: per visitor, and per visitor+email
    $who = client_ip() . '|' . strtolower($email);
    rate_limit('login-ip', client_ip(), 30, 900);
    rate_limit('login-account', $who, 5, 900);

    $stmt = $pdo->prepare("SELECT id, full_name, email, phone, password, user_type, email_verified, phone_verified FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // always run one password check, so response time does not reveal which emails exist
    $hash = $user ? (string)$user['password'] : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    if (password_verify($password, $hash) && $user) {
        rate_clear('login-account', $who);
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $user['id']]);
        }
        session_regenerate_id(true);
        unset($_SESSION['csrf']);

        $isAdmin = strtolower(trim((string)$user['user_type'])) === 'admin';

        // customers must finish verification before they are logged in
        if (!$isAdmin && !is_verified($user)) {
            start_verification((int)$user['id'], $hash);
            foreach (['email', 'phone'] as $ch) {
                if ($user[$ch . '_verified'] || ($ch === 'phone' && !phone_required())) continue;
                if (resend_wait($pdo, (int)$user['id'], $ch) === 0 && rate_allow('otp-send', (string)$user['id'], 6, 3600)) {
                    remember_demo($ch, issue_otp($pdo, (int)$user['id'], $ch, $user[$ch]));
                }
            }
            header('Location: verify.php');
            exit;
        }

        $_SESSION['user_id']   = $user['id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['user_type'] = $user['user_type'];

        if ($isAdmin) {
            $target = is_file(__DIR__ . '/admin/index.php') ? 'admin/index.php' : 'admin/orders.php';
            header("Location: $target");
            exit;
        }
        header("Location: index.php");
        exit;
    } else {
        // same message for both cases so attackers can't find valid emails
        $error = "Incorrect email or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | Food Order</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Poppins, "Segoe UI", Arial, sans-serif;
            background: linear-gradient(rgba(0,0,0,.65), rgba(0,0,0,.75)), url('img/bg.jpg') center/cover no-repeat fixed;
            padding: 20px;
        }
        .card {
            width: 100%;
            max-width: 880px;
            display: flex;
            background: #fff;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0,0,0,.45);
        }
        /* left banner */
        .side {
            flex: 1;
            padding: 50px 35px;
            color: #fff;
            background: linear-gradient(160deg, #ff7a18, #ff3d00);
            display: flex;
            flex-direction: column;
            justify-content: center;
            text-align: center;
        }
        .side i { font-size: 56px; margin-bottom: 18px; }
        .side h2 { margin: 0 0 10px; font-size: 28px; }
        .side p { margin: 0; opacity: .9; line-height: 1.6; font-size: 15px; }
        /* right form */
        .form-area { flex: 1; padding: 50px 40px; }
        .form-area h1 { margin: 0 0 6px; font-size: 28px; color: #222; }
        .form-area .sub { margin: 0 0 25px; color: #777; font-size: 14px; }

        .error {
            background: #fdecea;
            color: #c0392b;
            border-left: 4px solid #c0392b;
            padding: 10px 14px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 14px;
        }
        .field { position: relative; margin-bottom: 18px; }
        .field > i.icon {
            position: absolute; left: 14px; top: 50%;
            transform: translateY(-50%); color: #aaa;
        }
        .field input {
            width: 100%;
            padding: 13px 44px 13px 42px;
            border: 1.5px solid #e2e2e2;
            border-radius: 10px;
            font-size: 15px;
            font-family: inherit;
            outline: none;
            transition: .25s;
        }
        .field input:focus { border-color: #ff6a00; box-shadow: 0 0 0 4px rgba(255,106,0,.12); }
        .toggle {
            position: absolute; right: 14px; top: 50%;
            transform: translateY(-50%); cursor: pointer; color: #aaa;
        }
        .toggle:hover { color: #ff6a00; }

        .login-btn {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #ff7a18, #ff3d00);
            color: #fff;
            font-size: 16px;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: .25s;
        }
        .login-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(255,61,0,.35); }

        .bottom { text-align: center; margin-top: 22px; font-size: 14px; color: #666; }
        .bottom a { color: #ff4d00; font-weight: 600; text-decoration: none; }
        .bottom a:hover { text-decoration: underline; }
        .home-link { display: block; text-align: center; margin-top: 12px; font-size: 13px; color: #999; text-decoration: none; }
        .home-link:hover { color: #ff4d00; }

        @media (max-width: 720px) {
            .card { flex-direction: column; }
            .side { padding: 30px 20px; }
            .side i { font-size: 38px; margin-bottom: 8px; }
            .form-area { padding: 30px 24px; }
        }
    </style>
</head>
<body>

<div class="card">
    <div class="side">
        <i class="fa-solid fa-burger"></i>
        <h2>Welcome Back!</h2>
        <p>Login to order your favourite burgers, pizzas and sandwiches delivered fresh to your door.</p>
    </div>

    <div class="form-area">
        <h1>User Login</h1>
        <p class="sub">Enter your details to continue</p>

        <?php if ($error): ?>
            <div class="error"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="on">
            <?= csrf_field() ?>
            <div class="field">
                <i class="fa-solid fa-envelope icon"></i>
                <input type="email" name="email" placeholder="Email address"
                       value="<?= htmlspecialchars($email_value) ?>" required>
            </div>

            <div class="field">
                <i class="fa-solid fa-lock icon"></i>
                <input type="password" name="password" id="password" placeholder="Password" required>
                <i class="fa-solid fa-eye toggle" id="togglePass" title="Show / hide password"></i>
            </div>

            <button type="submit" class="login-btn">Login</button>
        </form>

        <div class="bottom">
            Don’t have an account? <a href="register.php">Register Now</a>
        </div>
        <a class="home-link" href="index.php"><i class="fa-solid fa-arrow-left"></i> Back to Home</a>
    </div>
</div>

<script>
    const pass = document.getElementById('password');
    const eye  = document.getElementById('togglePass');
    eye.addEventListener('click', function () {
        const show = pass.type === 'password';
        pass.type = show ? 'text' : 'password';
        eye.classList.toggle('fa-eye', !show);
        eye.classList.toggle('fa-eye-slash', show);
    });
</script>

</body>
</html>