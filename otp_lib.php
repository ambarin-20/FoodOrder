<?php
/* =====================================================================
   otp_lib.php - settings + helper functions for register / verify / login
   ===================================================================== */
if (session_status() === PHP_SESSION_NONE) session_start();

/* ---------- SETTINGS: you only edit these lines ---------- */
define('SMTP_USER', 'your-email@gmail.com');          // your personal Gmail, e.g. 'myname@gmail.com'
define('SMTP_PASS', 'abcdefghijklmnop');          // the 16-letter Gmail App Password
define('SMTP_NAME', 'Food Order');
define('SMS_TEST_MODE', true);    // true = phone code is shown on screen (no real SMS yet)

define('OTP_MINUTES', 5);         // code lifetime
define('OTP_MAX_ATTEMPTS', 5);    // wrong tries allowed
define('OTP_RESEND_SECONDS', 60); // wait before asking for a new code

/* ---------- Database ---------- */
try {
    $pdo = new PDO("mysql:host=localhost;dbname=my_database;charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $ex) {
    die("Database connection failed: " . $ex->getMessage());
}

/* ---------- Small helpers ---------- */
if (!function_exists('e')) {
    function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

function valid_phone(string $p): bool {
    return (bool)preg_match('/^01[3-9][0-9]{8}$/', $p);
}

/** 4 password rules, same as the strength meter on the register page */
function password_checks(string $p): array {
    return [
        strlen($p) >= 8,
        (bool)preg_match('/[A-Z]/', $p) && (bool)preg_match('/[a-z]/', $p),
        (bool)preg_match('/[0-9]/', $p),
        (bool)preg_match('/[^A-Za-z0-9]/', $p),
    ];
}

function make_code(): string {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/* ---------- Send email through Gmail SMTP (no library needed) ---------- */
function smtp_send(string $to, string $subject, string $body): array {
    $user = trim(SMTP_USER);
    $pass = str_replace(' ', '', SMTP_PASS);
    if ($user === '' || $pass === '') return [false, 'Gmail is not set up yet'];

    $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    $fp  = @stream_socket_client('ssl://smtp.gmail.com:465', $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) return [false, 'Could not connect to Gmail (' . $errstr . ')'];
    stream_set_timeout($fp, 15);

    $read = function () use ($fp) {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') break;
        }
        return $data;
    };
    $send = function (string $cmd, string $expect) use ($fp, $read) {
        fwrite($fp, $cmd . "\r\n");
        $r = $read();
        return [strncmp($r, $expect, 3) === 0, trim($r)];
    };

    $greet = $read();
    if (strncmp($greet, '220', 3) !== 0) { fclose($fp); return [false, 'Gmail did not answer']; }

    $steps = [
        ['EHLO localhost', '250'],
        ['AUTH LOGIN', '334'],
        [base64_encode($user), '334'],
        [base64_encode($pass), '235'],
        ['MAIL FROM:<' . $user . '>', '250'],
        ['RCPT TO:<' . $to . '>', '250'],
        ['DATA', '354'],
    ];
    foreach ($steps as [$cmd, $expect]) {
        [$ok, $reply] = $send($cmd, $expect);
        if (!$ok) { fclose($fp); return [false, 'Gmail said: ' . $reply]; }
    }

    $headers  = 'From: =?UTF-8?B?' . base64_encode(SMTP_NAME) . '?= <' . $user . ">\r\n";
    $headers .= 'To: <' . $to . ">\r\n";
    $headers .= 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n";
    $headers .= 'Date: ' . date('r') . "\r\n";
    $headers .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n";
    $msg = $headers . "\r\n" . chunk_split(base64_encode($body)) . "\r\n.";

    [$ok, $reply] = $send($msg, '250');
    $send('QUIT', '221');
    fclose($fp);
    return $ok ? [true, ''] : [false, 'Gmail said: ' . $reply];
}

/* ---------- OTP codes ---------- */
/** Make a new code for $channel ('email' or 'phone'), save its hash, and deliver it. */
function issue_otp(PDO $pdo, int $uid, string $channel, string $dest): array {
    $code = make_code();
    $pdo->prepare("DELETE FROM otp_codes WHERE user_id = ? AND channel = ?")->execute([$uid, $channel]);
    $pdo->prepare("INSERT INTO otp_codes (user_id, channel, code_hash, expires_at)
                   VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL " . OTP_MINUTES . " MINUTE))")
        ->execute([$uid, $channel, password_hash($code, PASSWORD_DEFAULT)]);

    if ($channel === 'email') {
        [$ok, $err] = smtp_send(
            $dest,
            'Your Food Order verification code',
            "Your verification code is: " . $code . "\r\n\r\nIt expires in " . OTP_MINUTES . " minutes.\r\nIf you did not sign up, please ignore this email."
        );
        return ['code' => $code, 'sent' => $ok, 'error' => $err];
    }

    // phone: no SMS company connected yet -> test mode (code goes to sms_log.txt + the screen)
    //@file_put_contents(__DIR__ . '/sms_log.txt', date('Y-m-d H:i:s') . ' to ' . $dest . ' : code ' . $code . "\r\n", FILE_APPEND);
    return ['code' => $code, 'sent' => false, 'error' => 'SMS test mode'];
}

/** Remember which codes must be shown on screen (only when they could not be really delivered). */
function remember_demo(string $channel, array $res): void {
    if ($channel === 'email') {
        if ($res['sent']) unset($_SESSION['demo']['email']);
        else $_SESSION['demo']['email'] = ['code' => $res['code'], 'why' => $res['error']];
    } else {
        if (SMS_TEST_MODE) $_SESSION['demo']['phone'] = ['code' => $res['code']];
    }
}

/** Check a code typed by the user. Returns [true|false, message]. */
function check_otp(PDO $pdo, int $uid, string $channel, string $input): array {
    $st = $pdo->prepare("SELECT *, (expires_at < NOW()) AS expired FROM otp_codes
                         WHERE user_id = ? AND channel = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$uid, $channel]);
    $row = $st->fetch();

    if (!$row)                                  return [false, 'No code found. Please press Resend.'];
    if ($row['expired'])                        return [false, 'This code has expired. Please press Resend.'];
    if ($row['attempts'] >= OTP_MAX_ATTEMPTS)   return [false, 'Too many wrong tries. Please press Resend.'];

    if (!password_verify(trim($input), $row['code_hash'])) {
        $pdo->prepare("UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?")->execute([$row['id']]);
        $left = OTP_MAX_ATTEMPTS - $row['attempts'] - 1;
        return [false, 'Wrong code. ' . $left . ' tries left.'];
    }

    $pdo->prepare("DELETE FROM otp_codes WHERE user_id = ? AND channel = ?")->execute([$uid, $channel]);
    $col = ($channel === 'email') ? 'email_verified' : 'phone_verified';
    $pdo->prepare("UPDATE users SET $col = 1 WHERE id = ?")->execute([$uid]);
    return [true, 'Verified'];
}

/** Seconds the user still has to wait before a new code can be requested. */
function resend_wait(PDO $pdo, int $uid, string $channel): int {
    $st = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM otp_codes
                         WHERE user_id = ? AND channel = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$uid, $channel]);
    $age = $st->fetchColumn();
    if ($age === false || $age === null) return 0;
    return max(0, OTP_RESEND_SECONDS - (int)$age);
}

/* ---------- Shared page layout for login / register / verify ---------- */
function auth_head(string $title, string $heading, string $sub = ''): void { ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | Food Order</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
 font-family:Poppins,"Segoe UI",Arial,sans-serif;
 background:linear-gradient(rgba(0,0,0,.65),rgba(0,0,0,.78)),url('img/bg.jpg') center/cover no-repeat fixed}
.box{width:100%;max-width:470px;background:#fff;border-radius:20px;padding:34px 34px 28px;box-shadow:0 20px 60px rgba(0,0,0,.45)}
.box h1{margin:0 0 4px;font-size:26px;color:#222}
.box .sub{margin:0 0 22px;color:#777;font-size:14px}
.field{position:relative;margin-bottom:14px}
.field>i.icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#aaa}
.field input{width:100%;padding:12px 42px 12px 40px;border:1.5px solid #e2e2e2;border-radius:10px;font-size:15px;font-family:inherit;outline:none;transition:.2s}
.field input:focus{border-color:#ff6a00;box-shadow:0 0 0 4px rgba(255,106,0,.12)}
.toggle{position:absolute;right:14px;top:50%;transform:translateY(-50%);cursor:pointer;color:#aaa}
.toggle:hover{color:#ff6a00}
.btn{width:100%;padding:13px;border:none;border-radius:10px;background:linear-gradient(135deg,#ff7a18,#ff3d00);color:#fff;font-size:16px;font-weight:600;font-family:inherit;cursor:pointer;transition:.2s}
.btn:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(255,61,0,.35)}
.btn:disabled{background:#ccc;cursor:not-allowed;transform:none;box-shadow:none}
.btn.small{width:auto;padding:8px 16px;font-size:13px}
.btn.ghost{background:#fff;color:#444;border:1.5px solid #ddd}
.btn.ghost:hover{box-shadow:none;border-color:#ff6a00;color:#ff4d00}
.err{background:#fdecea;color:#b3261e;border-left:4px solid #c0392b;padding:9px 13px;border-radius:8px;margin-bottom:12px;font-size:13px}
.ok{background:#e3f7e8;color:#1b7f3b;border-left:4px solid #1b9e47;padding:9px 13px;border-radius:8px;margin-bottom:12px;font-size:13px}
.demo{background:#fff8e1;color:#7a5b00;border:1.5px dashed #e0a800;padding:10px 13px;border-radius:8px;margin-bottom:12px;font-size:13px}
.demo b{font-size:20px;letter-spacing:4px;color:#222}
.bottom{text-align:center;margin-top:18px;font-size:14px;color:#666}
.bottom a{color:#ff4d00;font-weight:600;text-decoration:none}
.bottom a:hover{text-decoration:underline}
.hint{font-size:12px;margin:-6px 0 12px;color:#999}
.meter{font-family:Consolas,"Courier New",monospace;margin:2px 0 14px}
.meter-top{display:flex;justify-content:space-between;font-size:11px;margin-bottom:6px}
.meter-top span{font-weight:700;letter-spacing:.18em;color:#888;font-size:10px}
.segs{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;padding:4px;border:1px solid #e3e3e3;border-radius:8px;background:#f6f6f6}
.segs i{height:8px;border-radius:3px;background:#ddd;opacity:.5;transition:.3s}
.criteria{list-style:none;margin:8px 0 0;padding:8px 0 0;border-top:1px dashed #ccc;font-size:11px}
.criteria li{display:flex;align-items:center;gap:8px;margin-bottom:5px;color:#999;transition:.2s}
.criteria li.met{color:#222;font-weight:600}
.tick{width:16px;height:16px;border:1px solid #ddd;border-radius:3px;display:flex;align-items:center;justify-content:center;font-size:10px;color:transparent;background:#fff;transition:.2s}
.criteria li.met .tick{background:#bc3a28;border-color:#bc3a28;color:#fff6e8;transform:scale(1.1)}
.chan{border:1.5px solid #eee;border-radius:12px;padding:14px;margin-bottom:14px}
.chan h3{margin:0 0 4px;font-size:15px}
.chan .to{font-size:12px;color:#888;margin-bottom:10px;word-break:break-all}
.chan input{width:100%;padding:12px;font-size:22px;letter-spacing:8px;text-align:center;border:1.5px solid #e2e2e2;border-radius:10px;outline:none;font-family:Consolas,monospace}
.chan input:focus{border-color:#ff6a00}
.done{color:#1b9e47;font-weight:600}
.row{display:flex;gap:10px;flex-wrap:wrap;margin-top:6px}
</style>
</head>
<body>
<div class="box">
  <h1><?= e($heading) ?></h1>
  <?php if ($sub !== ''): ?><p class="sub"><?= e($sub) ?></p><?php endif; ?>
<?php }

function auth_foot(): void { ?>
</div>
</body>
</html>
<?php }