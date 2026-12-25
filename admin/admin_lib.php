<?php
/* admin/admin_lib.php - shared helpers for the admin panel */
require __DIR__ . '/../otp_lib.php';   // gives us the session, $pdo and e()

const ORDER_STATUSES = ['Pending', 'Preparing', 'Out for Delivery', 'Delivered', 'Cancelled'];

function tk($n): string { return '&#2547; ' . number_format((float)$n, 2); }

function status_badge(string $s): string {
    $map = ['Pending' => 'amber', 'Preparing' => 'blue', 'Out for Delivery' => 'purple',
            'Delivered' => 'green', 'Cancelled' => 'red',
            'Paid' => 'green', 'Unpaid' => 'amber', 'Failed' => 'red'];
    return '<span class="bd ' . ($map[$s] ?? 'gray') . '">' . e($s) . '</span>';
}

/* ---------- CSRF protection for every button that changes data ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        die('Invalid request. Please go back, refresh the page and try again.');
    }
}

/* ---------- Only the admin may enter ---------- */
function require_admin(): void {
    global $pdo;
    if (!isset($_SESSION['user_id'])) { header('Location: ../login.php'); exit; }

    // always check the database (so removing admin rights works immediately)
    $st = $pdo->prepare("SELECT user_type FROM users WHERE id = ?");
    $st->execute([(int)$_SESSION['user_id']]);
    if ($st->fetchColumn() !== 'admin') {
        http_response_code(403);
        admin_head('Access denied');
        echo '<div class="card" style="text-align:center"><h2>Access denied</h2><p>This area is only for the admin.</p><a class="btn" href="../index.php">Go to Home</a></div>';
        admin_foot();
        exit;
    }
}

/* ---------- Page layout ---------- */
function admin_head(string $title, string $active = ''): void {
    $links = ['index' => ['Dashboard', 'index.php'], 'orders' => ['Orders', 'orders.php']];
    if (file_exists(__DIR__ . '/foods.php')) $links['foods'] = ['Foods', 'foods.php'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Poppins,"Segoe UI",Arial,sans-serif;background:#f4f4f6;color:#333}
a{color:inherit;text-decoration:none}
.top{background:#111;color:#fff;padding:14px 4%;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
.top .brand{font-weight:700}.top .brand i{color:#ff6a00;margin-right:6px}
.top nav a{margin-left:18px;font-size:14px;opacity:.85;padding-bottom:3px}
.top nav a:hover{opacity:1;color:#ff8a3d}
.top nav a.on{opacity:1;border-bottom:2px solid #ff6a00}
.wrap{max-width:1150px;margin:26px auto;padding:0 18px}
h1{margin:0 0 18px;font-size:24px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:16px;margin-bottom:24px}
.stat{background:#fff;border-radius:14px;padding:18px;box-shadow:0 3px 14px rgba(0,0,0,.06)}
.stat small{color:#888;font-size:12px;text-transform:uppercase;letter-spacing:.5px}
.stat b{display:block;font-size:26px;margin-top:4px}
.card{background:#fff;border-radius:14px;padding:22px;box-shadow:0 3px 14px rgba(0,0,0,.06);margin-bottom:20px;overflow-x:auto}
.card h3{margin:0 0 14px}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{padding:11px 9px;text-align:left;border-bottom:1px solid #eee;vertical-align:middle}
th{font-size:11px;text-transform:uppercase;color:#888;letter-spacing:.5px}
.bd{display:inline-block;padding:3px 11px;border-radius:20px;font-size:12px;font-weight:600;white-space:nowrap}
.bd.green{background:#e3f7e8;color:#1b7f3b}.bd.amber{background:#fff3d6;color:#9a6a00}
.bd.red{background:#fde4e2;color:#b3261e}.bd.blue{background:#e1efff;color:#1e63b8}
.bd.purple{background:#efe6ff;color:#5b2db3}.bd.gray{background:#eee;color:#555}
.btn{display:inline-block;border:none;cursor:pointer;background:linear-gradient(135deg,#ff7a18,#ff3d00);color:#fff;padding:9px 18px;border-radius:9px;font-size:14px;font-weight:600;font-family:inherit}
.btn.ghost{background:#fff;color:#333;border:1.5px solid #ddd}
.btn.small{padding:6px 12px;font-size:12px}
select,input[type=text]{padding:9px 11px;border:1.5px solid #ddd;border-radius:9px;font-size:14px;font-family:inherit}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.tabs a{padding:7px 14px;border-radius:20px;background:#fff;border:1.5px solid #e3e3e3;font-size:13px}
.tabs a.on{background:#ff6a00;border-color:#ff6a00;color:#fff}
.flash{background:#e3f7e8;color:#1b7f3b;border-left:4px solid #1b9e47;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.kv{line-height:2;font-size:14px}.kv b{display:inline-block;min-width:130px;color:#777;font-weight:500}
@media(max-width:800px){.two{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="top">
  <div class="brand"><i class="fa-solid fa-user-shield"></i> Admin Panel</div>
  <nav>
    <?php foreach ($links as $key => [$label, $href]): ?>
      <a href="<?= e($href) ?>" class="<?= $key === $active ? 'on' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="../index.php">View Site</a>
    <a href="../logout.php">Logout</a>
  </nav>
</div>
<div class="wrap">
<?php if (!empty($_SESSION['flash'])): ?><div class="flash"><?= e($_SESSION['flash']) ?></div><?php unset($_SESSION['flash']); endif; ?>
<?php }

function admin_foot(): void { ?>
</div>
</body>
</html>
<?php }