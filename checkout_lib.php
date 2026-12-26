<?php
/* =====================================================================
   checkout_lib.php  -  shared settings + helper functions
   Used by: checkout.php, ssl_success.php, ssl_fail.php, ssl_cancel.php,
            order_success.php, my_orders.php
   ===================================================================== */
if (session_status() === PHP_SESSION_NONE) session_start();

/* ---------- 1) SSLCommerz SANDBOX settings ----------
   Register free at https://developer.sslcommerz.com/registration/
   You will get Store ID + Store Password by email. Paste them below.   */
define('SSL_STORE_ID',   '');
define('SSL_STORE_PASS', '');
define('SSL_SANDBOX',    true);   // true = test mode, false = live

/* ---------- 2) Database ---------- */
try {
    $pdo = new PDO("mysql:host=localhost;dbname=my_database;charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

/* ---------- 3) Small helpers ---------- */
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($n): string { return '&#2547; ' . number_format((float)$n, 2); }

function base_url(): string {
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $scheme = $https ? 'https' : 'http';
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    return $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir;
}

function require_login(): void {
    if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
}

function method_label(string $m): string {
    return $m === 'ONLINE' ? 'Online (SSLCommerz)' : 'Cash on Delivery';
}

function badge(string $text): string {
    $map = [
        'Paid' => 'green', 'Delivered' => 'green', 'Confirmed' => 'green',
        'Unpaid' => 'amber', 'Pending' => 'amber', 'Preparing' => 'blue',
        'Failed' => 'red', 'Cancelled' => 'red',
    ];
    $c = $map[$text] ?? 'gray';
    return '<span class="badge-s ' . $c . '">' . e($text) . '</span>';
}

/* ---------- 4) Cart summary (prices come from the DATABASE, not the session) ---------- */
function cart_summary(PDO $pdo): array {
    $qty = [];

    // Primary format used by site_lib.php / cart.php: $_SESSION['cart_map']
    $cartMap = $_SESSION['cart_map'] ?? [];
    if (is_array($cartMap) && $cartMap) {
        foreach ($cartMap as $k => $v) {
            if (is_array($v)) {
                $id = (int)($v['id'] ?? $v['food_id'] ?? $k);
                $q  = (int)($v['quantity'] ?? $v['qty'] ?? 1);
            } else {
                $id = (int)$k;
                $q  = (int)$v;
            }
            if ($id <= 0 || $q <= 0) continue;
            $qty[$id] = ($qty[$id] ?? 0) + $q;
        }
    }

    // Fallback for legacy format: $_SESSION['cart']
    if (!$qty && !empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $k => $it) {
            if (is_array($it)) {
                $id = (int)($it['id'] ?? $it['food_id'] ?? $k);
                $q  = (int)($it['quantity'] ?? $it['qty'] ?? 1);
            } else {
                $id = (int)$k;
                $q  = (int)$it;
            }
            if ($id <= 0 || $q <= 0) continue;
            $qty[$id] = ($qty[$id] ?? 0) + $q;
        }
    }

    if (!$qty) return ['items' => [], 'total' => 0.0];

    // Check if foods table has a discount percent column
    $discCol = null;
    try {
        $fCols = [];
        foreach ($pdo->query("SHOW COLUMNS FROM foods")->fetchAll() as $r) {
            $fCols[strtolower($r['Field'])] = $r['Field'];
        }
        foreach (['discount_percent', 'discount', 'discount_pct', 'offer_percent'] as $cand) {
            if (isset($fCols[$cand])) {
                $discCol = $fCols[$cand];
                break;
            }
        }
    } catch (Throwable $ex) {}

    $selectDisc = $discCol ? ", `$discCol` AS _disc" : ", 0 AS _disc";
    $ids = array_keys($qty);
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT id, title, price, image_name{$selectDisc} FROM foods WHERE id IN ($in) AND active='Yes'");
    $st->execute($ids);

    $items = [];
    $total = 0.0;
    foreach ($st->fetchAll() as $f) {
        $id        = (int)$f['id'];
        $q         = $qty[$id];
        $origPrice = (float)$f['price'];
        $disc      = max(0, min(90, (int)($f['_disc'] ?? 0)));
        $unitPrice = $disc > 0 ? round($origPrice * (100 - $disc) / 100, 2) : round($origPrice, 2);
        $line      = round($unitPrice * $q, 2);

        $items[] = [
            'id'         => $id,
            'title'      => $f['title'],
            'price'      => $unitPrice,
            'orig_price' => $origPrice,
            'discount'   => $disc,
            'image'      => $f['image_name'],
            'qty'        => $q,
            'line'       => $line,
        ];
        $total += $line;
    }
    return ['items' => $items, 'total' => round($total, 2)];
}

/* ---------- 5) SSLCommerz API ---------- */
function ssl_configured(): bool {
    $id = trim(SSL_STORE_ID); $pw = trim(SSL_STORE_PASS);
    return $id !== '' && $pw !== ''
        && stripos($id, 'YOUR_') !== 0 && stripos($id, 'apnar_') !== 0;
}
function ssl_host(): string {
    return SSL_SANDBOX ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
}

function ssl_request(string $url, ?array $post = null): array {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    if (SSL_SANDBOX) {
        // Local XAMPP often has no CA bundle -> skip certificate check in TEST mode only.
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    }
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false) return ['status' => 'FAILED', 'failedreason' => 'Connection error: ' . $err];
    $data = json_decode($body, true);
    return is_array($data) ? $data : ['status' => 'FAILED', 'failedreason' => 'Invalid response from gateway'];
}

/** Create a payment session. Returns ['ok'=>bool, 'url'=>string, 'error'=>string] */
function sslcommerz_init(array $order, string $base): array {
    $post = [
        'store_id'     => SSL_STORE_ID,
        'store_passwd' => SSL_STORE_PASS,
        'total_amount' => number_format((float)$order['total_price'], 2, '.', ''),
        'currency'     => 'BDT',
        'tran_id'      => $order['tran_id'],
        'success_url'  => $base . '/ssl_success.php',
        'fail_url'     => $base . '/ssl_fail.php',
        'cancel_url'   => $base . '/ssl_cancel.php',
        'cus_name'     => $order['full_name'],
        'cus_email'    => $order['email'],
        'cus_add1'     => $order['address'],
        'cus_city'     => 'Dhaka',
        'cus_postcode' => '1200',
        'cus_country'  => 'Bangladesh',
        'cus_phone'    => $order['phone'],
        'shipping_method'  => 'NO',
        'product_name'     => 'Food Order #' . $order['id'],
        'product_category' => 'Food',
        'product_profile'  => 'general',
    ];
    $res = ssl_request(ssl_host() . '/gwprocess/v4/api.php', $post);

    if (($res['status'] ?? '') === 'SUCCESS' && !empty($res['GatewayPageURL'])) {
        return ['ok' => true, 'url' => $res['GatewayPageURL'], 'error' => ''];
    }
    return ['ok' => false, 'url' => '', 'error' => $res['failedreason'] ?? 'Could not start payment.'];
}

/** Ask SSLCommerz whether a val_id is really a valid payment. */
function sslcommerz_validate(string $val_id): array {
    $url = ssl_host() . '/validator/api/validationserverAPI.php?' . http_build_query([
        'val_id' => $val_id, 'store_id' => SSL_STORE_ID, 'store_passwd' => SSL_STORE_PASS,
        'v' => 1, 'format' => 'json',
    ]);
    return ssl_request($url);
}

/* ---------- 6) Page layout (shared look) ---------- */
function page_head(string $title): void { ?>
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
body{margin:0;font-family:Poppins,"Segoe UI",Arial,sans-serif;background:#f4f4f6;color:#333}
a{color:inherit;text-decoration:none}
.topbar{background:#111;color:#fff;padding:14px 5%;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
.topbar .brand{font-weight:700;font-size:18px}.topbar .brand i{color:#ff6a00;margin-right:6px}
.topbar nav a{margin-left:20px;font-size:14px;opacity:.9}.topbar nav a:hover{color:#ff8a3d;opacity:1}
.wrap{max-width:1050px;margin:30px auto;padding:0 18px}
h1{margin:0 0 20px;font-size:26px}
.grid{display:grid;grid-template-columns:1.2fr 1fr;gap:24px;align-items:start}
.card{background:#fff;border-radius:16px;padding:26px;box-shadow:0 4px 18px rgba(0,0,0,.07)}
.card h3{margin:0 0 16px}
label{display:block;font-size:13px;font-weight:500;margin:12px 0 5px;color:#555}
input[type=text],input[type=email],textarea{width:100%;padding:11px 13px;border:1.5px solid #e1e1e1;border-radius:10px;font-size:15px;font-family:inherit;outline:none}
input:focus,textarea:focus{border-color:#ff6a00;box-shadow:0 0 0 4px rgba(255,106,0,.12)}
textarea{min-height:80px;resize:vertical}
.method{display:flex;gap:12px;align-items:flex-start;border:2px solid #e5e5e5;border-radius:12px;padding:14px;margin-top:10px;cursor:pointer;transition:.2s}
.method input{margin-top:4px;accent-color:#ff6a00}
.method.sel{border-color:#ff6a00;background:#fff6ef}
.method.disabled{opacity:.55;cursor:not-allowed}
.method b{display:block;font-size:15px}.method small{color:#777}
.btn{display:inline-block;border:none;cursor:pointer;background:linear-gradient(135deg,#ff7a18,#ff3d00);color:#fff;padding:13px 22px;border-radius:10px;font-size:16px;font-weight:600;font-family:inherit;transition:.2s}
.btn:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(255,61,0,.3)}
.btn.full{width:100%;margin-top:18px}
.btn.ghost{background:#fff;color:#333;border:1.5px solid #ddd}
.btn.ghost:hover{box-shadow:none;border-color:#ff6a00;color:#ff4d00}
.err{background:#fdecea;color:#b3261e;border-left:4px solid #c0392b;padding:10px 14px;border-radius:8px;margin-bottom:14px;font-size:14px}
.sum-row{display:flex;justify-content:space-between;gap:10px;padding:10px 0;border-bottom:1px dashed #e5e5e5;font-size:14px}
.sum-row:last-child{border-bottom:none}
.sum-item{display:flex;gap:12px;align-items:center}
.sum-item img{width:48px;height:48px;object-fit:cover;border-radius:8px}
.total{display:flex;justify-content:space-between;font-size:19px;font-weight:700;margin-top:14px;padding-top:14px;border-top:2px solid #eee}
.badge-s{display:inline-block;padding:3px 11px;border-radius:20px;font-size:12px;font-weight:600}
.badge-s.green{background:#e3f7e8;color:#1b7f3b}.badge-s.amber{background:#fff3d6;color:#9a6a00}
.badge-s.red{background:#fde4e2;color:#b3261e}.badge-s.blue{background:#e1efff;color:#1e63b8}.badge-s.gray{background:#eee;color:#555}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{padding:12px 10px;text-align:left;border-bottom:1px solid #eee}
th{font-size:12px;text-transform:uppercase;color:#888;letter-spacing:.5px}
.center{text-align:center}.big-icon{font-size:60px;margin-bottom:10px}
.ok{color:#1b9e47}.bad{color:#d93025}
.actions{display:flex;gap:12px;flex-wrap:wrap;justify-content:center;margin-top:22px}
@media(max-width:800px){.grid{grid-template-columns:1fr}.topbar nav a{margin-left:12px}}
</style>
</head>
<body>
<div class="topbar">
  <div class="brand"><i class="fa-solid fa-burger"></i> Food Order</div>
  <nav>
    <a href="index.php">Home</a>
    <a href="foods.php">Foods</a>
    <a href="cart.php"><i class="fa-solid fa-cart-shopping"></i> Cart</a>
    <?php if (isset($_SESSION['user_id'])): ?>
      <a href="my_orders.php">My Orders</a>
      <a href="logout.php">Logout</a>
    <?php else: ?>
      <a href="login.php">Login</a>
    <?php endif; ?>
  </nav>
</div>
<div class="wrap">
<?php }

function page_foot(): void { ?>
</div>
</body>
</html>
<?php }

/** Shared screen for failed / cancelled payment. Marks the order and stops. */
function payment_problem_page(PDO $pdo, string $newStatus, string $title, string $msg): void {
    $tran_id = $_POST['tran_id'] ?? $_GET['tran_id'] ?? '';
    if ($tran_id !== '') {
        $st = $pdo->prepare("UPDATE orders SET payment_status = ? WHERE tran_id = ? AND payment_status = 'Unpaid'");
        $st->execute([$newStatus, $tran_id]);
    }
    page_head($title); ?>
    <div class="card center" style="max-width:560px;margin:40px auto">
        <div class="big-icon bad"><i class="fa-solid <?= $newStatus === 'Cancelled' ? 'fa-circle-xmark' : 'fa-triangle-exclamation' ?>"></i></div>
        <h2 style="margin:0 0 8px"><?= e($title) ?></h2>
        <p style="color:#666"><?= e($msg) ?></p>
        <p style="color:#888;font-size:14px">Your cart is still saved, so you can try again or choose Cash on Delivery.</p>
        <div class="actions">
            <a class="btn" href="cart.php">Back to Cart</a>
            <a class="btn ghost" href="my_orders.php">My Orders</a>
        </div>
    </div>
    <?php page_foot();
    exit;
}