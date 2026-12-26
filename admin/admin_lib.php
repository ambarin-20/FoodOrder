<?php
/* admin/admin_lib.php - GeoSales-inspired theme & shared helpers for FoodOrder Admin */
date_default_timezone_set('Asia/Dhaka');
if (session_status() === PHP_SESSION_NONE) {
    session_name('FO_ADMIN_SESS');
}
require __DIR__ . '/../otp_lib.php'; // gives session, $pdo and e()

const ORDER_STATUSES = [
    'Pending',
    'Confirmed',
    'Preparing',
    'Ready',
    'Out for Delivery',
    'Delivered',
    'Cancelled',
];

function tk($n): string {
    return '&#2547; ' . number_format((float)$n, 2);
}

function admin_has_col(PDO $pdo, string $table, string $col): bool {
    static $cache = [];
    if (!isset($cache[$table])) {
        $cache[$table] = [];
        try {
            foreach ($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll() as $r) {
                $cache[$table][$r['Field']] = true;
            }
        } catch (Throwable $ex) {}
    }
    return isset($cache[$table][$col]);
}

function admin_has_table(PDO $pdo, string $table): bool {
    static $cache = [];
    if (!array_key_exists($table, $cache)) {
        try {
            $st = $pdo->prepare("SHOW TABLES LIKE ?");
            $st->execute([$table]);
            $cache[$table] = (bool)$st->fetchColumn();
        } catch (Throwable $ex) {
            $cache[$table] = false;
        }
    }
    return $cache[$table];
}

function admin_discount_price(float $price, int $disc): float {
    $disc = max(0, min(90, $disc));
    if ($disc <= 0) return round($price, 2);
    return round($price * (100 - $disc) / 100, 2);
}

function admin_food_emoji(string $title): string {
    $t = strtolower($title);
    if (strpos($t, 'burger') !== false) return '&#127828;';
    if (strpos($t, 'pizza') !== false) return '&#127829;';
    if (strpos($t, 'sandwich') !== false) return '&#129386;';
    if (strpos($t, 'biryani') !== false || strpos($t, 'rice') !== false) return '&#127835;';
    if (strpos($t, 'chicken') !== false || strpos($t, 'kebab') !== false) return '&#127831;';
    if (strpos($t, 'noodle') !== false || strpos($t, 'pasta') !== false) return '&#127836;';
    if (strpos($t, 'snack') !== false) return '&#127839;';
    if (strpos($t, 'dessert') !== false) return '&#127856;';
    if (strpos($t, 'beverage') !== false || strpos($t, 'drink') !== false) return '&#129380;';
    return '&#127869;';
}

function admin_order_code(int $id): string {
    return 'FO-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

/* ---------- 1-Click Order Flow Helpers ---------- */
function admin_order_next_meta(string $status): ?array {
    switch (trim($status)) {
        case '':
        case 'Pending':
            return ['next' => 'Confirmed',        'label' => 'Confirm',         'icon' => 'fa-check',              'cls' => 'qb-confirm'];
        case 'Confirmed':
            return ['next' => 'Preparing',        'label' => 'Start Preparing', 'icon' => 'fa-fire-burner',        'cls' => 'qb-prepare'];
        case 'Preparing':
            return ['next' => 'Ready',            'label' => 'Mark Ready',      'icon' => 'fa-bag-shopping',       'cls' => 'qb-ready'];
        case 'Ready':
            return ['next' => 'Out for Delivery', 'label' => 'Dispatch',        'icon' => 'fa-motorcycle',         'cls' => 'qb-dispatch'];
        case 'Out for Delivery':
            return ['next' => 'Delivered',        'label' => 'Mark Delivered',  'icon' => 'fa-house-circle-check', 'cls' => 'qb-deliver'];
        default:
            return null;
    }
}

function admin_order_prev_status(string $status): ?string {
    switch (trim($status)) {
        case 'Confirmed':        return 'Pending';
        case 'Preparing':        return 'Confirmed';
        case 'Ready':            return 'Preparing';
        case 'Out for Delivery': return 'Ready';
        case 'Delivered':        return 'Out for Delivery';
        case 'Cancelled':        return 'Pending';
        default:                 return null;
    }
}

function admin_order_action_buttons(int $id, string $status): string {
    $s    = trim($status);
    if ($s === '') $s = 'Pending';
    $code = e(admin_order_code($id));
    $next = admin_order_next_meta($s);
    $prev = admin_order_prev_status($s);

    $html = '<div class="fo-act-group">';

    if ($next) {
        $html .= '<button type="button" class="fo-qbtn ' . e($next['cls']) . '"'
               . ' data-flow-next="' . e($next['next']) . '"'
               . ' data-order-id="' . $id . '"'
               . ' data-order-code="' . $code . '"'
               . ' title="Move to ' . e($next['next']) . '">'
               . '<i class="fa-solid ' . e($next['icon']) . '"></i>'
               . '<span>' . e($next['label']) . '</span></button>';
    } elseif ($s === 'Delivered') {
        $html .= '<span class="fo-done-chip"><i class="fa-solid fa-check-double"></i> Done</span>';
    } elseif ($s === 'Cancelled') {
        $html .= '<button type="button" class="fo-qbtn qb-restore"'
               . ' data-flow-next="Pending"'
               . ' data-order-id="' . $id . '"'
               . ' data-order-code="' . $code . '"'
               . ' title="Restore to Pending">'
               . '<i class="fa-solid fa-rotate-left"></i><span>Restore</span></button>';
    }

    if ($prev && $s !== 'Cancelled') {
        $html .= '<button type="button" class="fo-ic-btn"'
               . ' data-flow-prev="' . e($prev) . '"'
               . ' data-order-id="' . $id . '"'
               . ' data-order-code="' . $code . '"'
               . ' title="Step back to ' . e($prev) . '"'
               . ' aria-label="Step back to ' . e($prev) . '">'
               . '<i class="fa-solid fa-rotate-left"></i></button>';
    }

    if ($s !== 'Delivered' && $s !== 'Cancelled') {
        $html .= '<button type="button" class="fo-ic-btn cancel"'
               . ' data-flow-cancel="1"'
               . ' data-order-id="' . $id . '"'
               . ' data-order-code="' . $code . '"'
               . ' title="Cancel order"'
               . ' aria-label="Cancel order">'
               . '<i class="fa-solid fa-xmark"></i></button>';
    }

    $html .= '<a class="fo-ic-btn" href="order.php?id=' . $id . '" title="Order details" aria-label="Order details">'
           . '<i class="fa-solid fa-arrow-up-right-from-square"></i></a>';

    $html .= '</div>';
    return $html;
}

function admin_order_counts(PDO $pdo): array {
    $raw = [];
    try {
        $raw = $pdo->query("SELECT COALESCE(NULLIF(status,''),'Pending') AS st, COUNT(*) FROM orders GROUP BY st")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable $ex) {}

    $map = [];
    $all = 0;
    foreach (ORDER_STATUSES as $st) {
        $c = (int)($raw[$st] ?? 0);
        $map[$st] = $c;
        $all += $c;
    }
    $active = max(0, $all - $map['Delivered'] - $map['Cancelled']);
    return [
        'all'       => $all,
        'active'    => $active,
        'delivered' => $map['Delivered'],
        'cancelled' => $map['Cancelled'],
        'statuses'  => $map,
    ];
}

/* ---------- Shared order status updater (used by AJAX, order.php & bulk action) ---------- */
function admin_update_order_status(PDO $pdo, int $id, string $new): bool {
    if (!in_array($new, ORDER_STATUSES, true)) return false;

    $st = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $st->execute([$id]);
    $order = $st->fetch();
    if (!$order) return false;

    $oldStatus = trim((string)($order['status'] ?? 'Pending'));
    if ($oldStatus === '') $oldStatus = 'Pending';
    if ($oldStatus === $new) return false;

    $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?")->execute([$new, $id]);

    $seq = ['Pending', 'Confirmed', 'Preparing', 'Ready', 'Out for Delivery', 'Delivered'];
    $tsMap = [
        'Confirmed'        => 'confirmed_at',
        'Preparing'        => 'preparing_at',
        'Ready'            => 'ready_at',
        'Out for Delivery' => 'out_for_delivery_at',
        'Delivered'        => 'delivered_at',
    ];

    $oldIdx = array_search($oldStatus, $seq, true);
    $newIdx = array_search($new, $seq, true);

    $tsCol = $tsMap[$new] ?? null;
    if ($tsCol && admin_has_col($pdo, 'orders', $tsCol)) {
        $pdo->prepare("UPDATE orders SET `$tsCol` = NOW() WHERE id = ?")->execute([$id]);
    }

    // Moving backward clears timestamps for future stages so customer timeline stays clean
    if ($oldIdx !== false && $newIdx !== false && $newIdx < $oldIdx) {
        foreach ($seq as $idx => $stName) {
            if ($idx > $newIdx && isset($tsMap[$stName])) {
                $col = $tsMap[$stName];
                if (admin_has_col($pdo, 'orders', $col)) {
                    $pdo->prepare("UPDATE orders SET `$col` = NULL WHERE id = ?")->execute([$id]);
                }
            }
        }
    } elseif ($oldStatus === 'Delivered' && $new !== 'Delivered' && admin_has_col($pdo, 'orders', 'delivered_at')) {
        $pdo->prepare("UPDATE orders SET delivered_at = NULL WHERE id = ?")->execute([$id]);
    }

    if ($oldStatus === 'Cancelled' && $new === 'Pending') {
        foreach ($tsMap as $col) {
            if (admin_has_col($pdo, 'orders', $col)) {
                $pdo->prepare("UPDATE orders SET `$col` = NULL WHERE id = ?")->execute([$id]);
            }
        }
    }

    if (admin_has_col($pdo, 'orders', 'status_updated_at')) {
        $pdo->prepare("UPDATE orders SET status_updated_at = NOW() WHERE id = ?")->execute([$id]);
    }

    if (admin_has_col($pdo, 'orders', 'payment_status')) {
        $pm = $order['payment_method'] ?? 'COD';
        $ps = $order['payment_status'] ?? 'Unpaid';
        $hasPaidAt = admin_has_col($pdo, 'orders', 'paid_at');

        if ($pm === 'COD') {
            if ($new === 'Delivered') {
                if ($hasPaidAt) {
                    $pdo->prepare("UPDATE orders SET payment_status = 'Paid', paid_at = NOW() WHERE id = ?")->execute([$id]);
                } else {
                    $pdo->prepare("UPDATE orders SET payment_status = 'Paid' WHERE id = ?")->execute([$id]);
                }
            } elseif ($new === 'Cancelled' && $ps === 'Unpaid') {
                $pdo->prepare("UPDATE orders SET payment_status = 'Cancelled' WHERE id = ?")->execute([$id]);
            } elseif ($oldStatus === 'Delivered') {
                if ($hasPaidAt) {
                    $pdo->prepare("UPDATE orders SET payment_status = 'Unpaid', paid_at = NULL WHERE id = ?")->execute([$id]);
                } else {
                    $pdo->prepare("UPDATE orders SET payment_status = 'Unpaid' WHERE id = ?")->execute([$id]);
                }
            } elseif ($oldStatus === 'Cancelled' && $ps === 'Cancelled') {
                $pdo->prepare("UPDATE orders SET payment_status = 'Unpaid' WHERE id = ?")->execute([$id]);
            }
        }
    }
    return true;
}

/* ---------- GeoSales-style status pills ---------- */
function status_badge(string $s): string {
    switch ($s) {
        case '':
        case 'Pending':
            return '<span class="fo-pill st-pending"><svg class="spin-dot" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="1.8" stroke-dasharray="2.2 2.2"/></svg><span>Pending</span></span>';
        case 'Confirmed':
            return '<span class="fo-pill st-confirmed"><i class="fa-regular fa-circle-check"></i><span>Confirmed</span></span>';
        case 'Preparing':
            return '<span class="fo-pill st-preparing"><i class="fa-solid fa-fire-burner"></i><span>Preparing</span></span>';
        case 'Ready':
            return '<span class="fo-pill st-ready"><i class="fa-solid fa-bag-shopping"></i><span>Ready</span></span>';
        case 'Out for Delivery':
            return '<span class="fo-pill st-transit"><i class="fa-solid fa-motorcycle"></i><span>Out for Delivery</span></span>';
        case 'Delivered':
        case 'Paid':
        case 'Yes':
            return '<span class="fo-pill st-done"><i class="fa-solid fa-circle-check"></i><span>' . e($s === 'Yes' ? 'Active' : $s) . '</span></span>';
        case 'Cancelled':
        case 'Failed':
        case 'No':
            return '<span class="fo-pill st-cancel"><i class="fa-regular fa-circle-xmark"></i><span>' . e($s === 'No' ? 'Hidden' : $s) . '</span></span>';
        case 'Unpaid':
            return '<span class="fo-pill st-warn"><i class="fa-regular fa-clock"></i><span>Unpaid</span></span>';
        default:
            return '<span class="fo-pill st-gray">' . e($s) . '</span>';
    }
}

/* ---------- CSRF protection ---------- */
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

/* ---------- Admin access guard ---------- */
function require_admin(): void {
    global $pdo;
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
    $st = $pdo->prepare("SELECT user_type FROM users WHERE id = ? LIMIT 1");
    $st->execute([(int)$_SESSION['user_id']]);
    if (strtolower(trim((string)$st->fetchColumn())) !== 'admin') {
        http_response_code(403);
        admin_head('Access denied');
        echo '<div class="fo-panel" style="text-align:center;padding:48px 24px">'
           . '<h2 style="margin:0 0 8px">Access denied</h2>'
           . '<p style="color:var(--muted);margin:0 0 20px">This area is only for FoodOrder admins.</p>'
           . '<div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">'
           . '<a class="fo-btn ghost" href="../index.php">Go to Storefront</a>'
           . '<a class="fo-btn primary" href="logout.php" data-no-confirm="1">Login as Admin</a>'
           . '</div></div>';
        admin_foot();
        exit;
    }
}

/* ---------- Shell layout ---------- */
function admin_head(string $title, string $active = ''): void {
    global $pdo;

    $activeOrdersCount = 0;
    $msgCount = 0;
    try {
        $activeOrdersCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE COALESCE(NULLIF(status,''),'Pending') NOT IN ('Delivered','Cancelled')")->fetchColumn();
    } catch (Throwable $ex) {}
    try {
        if (admin_has_table($pdo, 'contact_messages')) {
            $msgCount = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn();
        }
    } catch (Throwable $ex) {}

    $dock = [
        ['id' => 'index',     'label' => 'Dashboard',         'href' => 'index.php',     'icon' => 'fa-table-cells-large', 'dot' => false],
        ['id' => 'orders',    'label' => 'Orders & Dispatch', 'href' => 'orders.php',    'icon' => 'fa-bag-shopping',      'dot' => $activeOrdersCount > 0],
        ['id' => 'foods',     'label' => 'Foods & Discounts', 'href' => 'foods.php',     'icon' => 'fa-percent',           'dot' => false],
        ['id' => 'messages',  'label' => 'Customer Messages', 'href' => 'messages.php',  'icon' => 'fa-message',           'dot' => $msgCount > 0],
        ['id' => 'customers', 'label' => 'Customers',         'href' => 'customers.php', 'icon' => 'fa-users',             'dot' => false],
    ];
    $dock = array_values(array_filter($dock, fn($item) => file_exists(__DIR__ . '/' . $item['href'])));
    $adminName = $_SESSION['full_name'] ?? 'Admin';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="fo-csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> &middot; FoodOrder Admin</title>
<script>
(function(){
  try {
    var saved = localStorage.getItem('fo_admin_theme');
    if (saved === 'light' || saved === 'dark') {
      document.documentElement.setAttribute('data-theme', saved);
    }
  } catch (e) {}
})();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
  :root,
  html[data-theme="dark"] {
    --stage: #0d0c0b;
    --grid-dot: rgba(255, 255, 255, 0.045);
    --shell: rgba(20, 18, 16, 0.96);
    --dock: #100e0d;
    --surface: #181513;
    --surface-2: #211d1a;
    --surface-hover: rgba(255, 255, 255, 0.03);
    --border: rgba(255, 255, 255, 0.09);
    --border-strong: rgba(255, 255, 255, 0.16);
    --text: #f5f2ee;
    --text-2: #d3cbc4;
    --muted: #988e86;
    --accent: #ff6a00;
    --accent-2: #ff3d00;
    --accent-soft: rgba(255, 106, 0, 0.12);
    --accent-border: rgba(255, 122, 24, 0.34);
    --accent-glow: rgba(255, 106, 0, 0.32);
    --shadow: 0 28px 70px rgba(0, 0, 0, 0.55);
    --input-bg: #1e1a17;
    --pill-bar-bg: #1c1815;
    --pill-active-bg: #2a2420;
    --row-sel-bg: rgba(255, 106, 0, 0.075);
    --green-tx: #4ade80; --green-bg: rgba(34, 197, 94, 0.12); --green-bd: rgba(34, 197, 94, 0.32);
    --teal-tx: #2dd4bf;  --teal-bg: rgba(20, 184, 166, 0.12); --teal-bd: rgba(20, 184, 166, 0.32);
    --blue-tx: #60a5fa;  --blue-bg: rgba(59, 130, 246, 0.12); --blue-bd: rgba(59, 130, 246, 0.32);
    --purp-tx: #c084fc;  --purp-bg: rgba(168, 85, 247, 0.13); --purp-bd: rgba(168, 85, 247, 0.32);
    --amber-tx: #fbbf24; --amber-bg: rgba(245, 158, 11, 0.12); --amber-bd: rgba(245, 158, 11, 0.34);
    --rose-tx: #fb7185;  --rose-bg: rgba(244, 63, 94, 0.11);  --rose-bd: rgba(244, 63, 94, 0.42);
    --ora-tx: #ff8c38;   --ora-bg: rgba(255, 106, 0, 0.14);   --ora-bd: rgba(255, 122, 24, 0.38);
  }
  html[data-theme="light"] {
    --stage: #f3eee9;
    --grid-dot: rgba(30, 20, 10, 0.055);
    --shell: rgba(255, 255, 255, 0.97);
    --dock: #faf7f4;
    --surface: #ffffff;
    --surface-2: #f7f2ed;
    --surface-hover: rgba(255, 106, 0, 0.035);
    --border: #e7ddd4;
    --border-strong: #d6c8bc;
    --text: #1f1a17;
    --text-2: #4a413b;
    --muted: #786e66;
    --accent: #ff5500;
    --accent-2: #e03700;
    --accent-soft: #fff1e8;
    --accent-border: #ffc49d;
    --accent-glow: rgba(255, 85, 0, 0.22);
    --shadow: 0 20px 55px rgba(40, 24, 12, 0.10);
    --input-bg: #f9f5f1;
    --pill-bar-bg: #f3ede7;
    --pill-active-bg: #ffffff;
    --row-sel-bg: rgba(255, 90, 0, 0.06);
    --green-tx: #15803d; --green-bg: #e7f7ec; --green-bd: #b5e4c3;
    --teal-tx: #0f766e;  --teal-bg: #e6f7f5;  --teal-bd: #ace3dc;
    --blue-tx: #1d4ed8;  --blue-bg: #e8f1ff;  --blue-bd: #bcd4fc;
    --purp-tx: #6d28d9;  --purp-bg: #f3e8ff;  --purp-bd: #d8b4fe;
    --amber-tx: #b45309; --amber-bg: #fff5e0; --amber-bd: #fcd38a;
    --rose-tx: #be123c;  --rose-bg: #fff0f2;  --rose-bd: #fda4af;
    --ora-tx: #c2410c;   --ora-bg: #fff0e5;   --ora-bd: #fdba8c;
  }

  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }
  body {
    font-family: 'Poppins', 'Segoe UI', Arial, sans-serif;
    min-height: 100vh;
    background: var(--stage);
    color: var(--text);
    background-image: radial-gradient(var(--grid-dot) 1px, transparent 1px);
    background-size: 24px 24px;
    padding: 18px;
    transition: background-color .2s, color .2s;
  }
  a { color: inherit; text-decoration: none; }
  button, input, select, textarea { font-family: inherit; }
  .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; }

  /* Floating outer shell */
  .fo-shell {
    position: relative;
    max-width: 1360px;
    margin: 0 auto;
    min-height: calc(100vh - 36px);
    border-radius: 22px;
    border: 1px solid var(--border);
    background: var(--shell);
    box-shadow: var(--shadow);
    overflow: hidden;
    display: flex;
    flex-direction: row;
  }
  .fo-shell::before, .fo-shell::after {
    content: "";
    position: absolute;
    pointer-events: none;
    border-radius: 50%;
    filter: blur(70px);
    z-index: 0;
  }
  .fo-shell::before {
    width: 380px; height: 380px;
    top: -150px; right: -120px;
    background: rgba(255, 106, 0, 0.11);
  }
  .fo-shell::after {
    width: 300px; height: 300px;
    bottom: -140px; left: -60px;
    background: rgba(255, 166, 0, 0.06);
  }

  /* Left vertical navigation dock */
  .fo-dock {
    position: relative;
    z-index: 25;
    width: 68px;
    flex-shrink: 0;
    background: var(--dock);
    border-right: 1px solid var(--border);
    padding: 20px 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
  }
  .fo-brand-box {
    position: relative;
    width: 42px; height: 42px;
    border-radius: 13px;
    margin-bottom: 18px;
    display: flex; align-items: center; justify-content: center;
    background: linear-gradient(145deg, rgba(255,122,24,.26), rgba(255,61,0,.10));
    border: 1px solid var(--accent-border);
    color: var(--accent);
    box-shadow: 0 0 18px var(--accent-glow);
    font-size: 18px;
    transition: transform .15s;
  }
  .fo-brand-box:hover { transform: scale(1.05); }

  .fo-dock-nav {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    width: 100%;
  }
  .fo-dock-btn {
    position: relative;
    width: 42px; height: 42px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    color: var(--muted);
    background: transparent;
    border: 1px solid transparent;
    cursor: pointer;
    font-size: 16px;
    transition: .16s;
  }
  .fo-dock-btn:hover {
    color: var(--text);
    background: var(--surface-hover);
    border-color: var(--border);
  }
  .fo-dock-btn.on {
    color: var(--accent);
    background: var(--accent-soft);
    border-color: var(--accent-border);
    box-shadow: 0 0 16px var(--accent-glow);
  }
  .fo-dock-btn.on::before {
    content: "";
    position: absolute;
    left: -13px;
    top: 50%; transform: translateY(-50%);
    width: 4px; height: 18px;
    border-radius: 0 4px 4px 0;
    background: var(--accent);
    box-shadow: 0 0 10px var(--accent);
  }
  .fo-dock-dot {
    position: absolute;
    top: 8px; right: 8px;
    width: 8px; height: 8px;
    border-radius: 50%;
    background: #ff9f1c;
    box-shadow: 0 0 0 2px var(--dock);
  }
  .fo-dock-dot[hidden] { display: none; }
  .fo-dock-bottom {
    margin-top: auto;
    padding-top: 16px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
  }
  .fo-tip {
    pointer-events: none;
    position: absolute;
    left: 56px; top: 50%;
    transform: translateY(-50%) translateX(-4px);
    opacity: 0;
    white-space: nowrap;
    background: #141210;
    color: #fff;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 8px;
    padding: 5px 10px;
    font-size: 12px;
    font-weight: 500;
    box-shadow: 0 10px 24px rgba(0,0,0,.35);
    transition: opacity .15s, transform .15s;
    z-index: 50;
  }
  @media (min-width: 861px) {
    .fo-dock-btn:hover .fo-tip,
    .fo-brand-box:hover .fo-tip {
      opacity: 1;
      transform: translateY(-50%) translateX(0);
    }
  }

  /* Main workspace */
  .fo-main {
    position: relative;
    z-index: 2;
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    padding: 20px 28px 28px;
  }

  /* Workspace top bar */
  .fo-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
    padding-bottom: 18px;
    border-bottom: 1px solid var(--border);
  }
  .fo-top-brand {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
  }
  .fo-live-dot {
    width: 9px; height: 9px;
    border-radius: 50%;
    background: var(--accent);
    box-shadow: 0 0 10px var(--accent);
    flex-shrink: 0;
  }
  .fo-top-brand strong {
    font-size: 15.5px;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--text);
  }
  .fo-top-brand span {
    font-size: 12px;
    color: var(--muted);
    padding-left: 10px;
    border-left: 1px solid var(--border);
    white-space: nowrap;
  }
  .fo-top-right {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
  }
  .fo-top-links {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-right: 4px;
  }
  .fo-top-links a {
    position: relative;
    padding: 4px 0;
    font-size: 13px;
    font-weight: 500;
    color: var(--muted);
    transition: color .15s;
    white-space: nowrap;
  }
  .fo-top-links a:hover,
  .fo-top-links a.on {
    color: var(--text);
    font-weight: 600;
  }
  .fo-top-links a.on::after {
    content: "";
    position: absolute;
    left: 0; right: 0; bottom: -2px;
    height: 2px;
    border-radius: 99px;
    background: var(--accent);
  }

  .fo-chip-btn {
    height: 32px;
    padding: 0 11px;
    border-radius: 999px;
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--text-2);
    font-size: 12px;
    font-weight: 500;
    display: inline-flex; align-items: center; gap: 6px;
    cursor: pointer;
    transition: .15s;
    white-space: nowrap;
  }
  .fo-chip-btn:hover {
    border-color: var(--border-strong);
    color: var(--text);
  }
  .fo-cta-pill {
    height: 32px;
    padding: 0 13px;
    border-radius: 999px;
    border: 1px solid var(--accent-border);
    background: var(--accent-soft);
    color: var(--accent);
    font-size: 12px;
    font-weight: 600;
    display: inline-flex; align-items: center; gap: 6px;
    box-shadow: 0 0 14px rgba(255, 106, 0, 0.16);
    transition: .15s;
    white-space: nowrap;
  }
  .fo-cta-pill:hover {
    background: linear-gradient(135deg, #ff7a18, #ff3d00);
    color: #fff;
    border-color: transparent;
  }

  /* Flash banner */
  .fo-flash {
    margin-top: 16px;
    padding: 11px 15px;
    border-radius: 12px;
    background: var(--green-bg);
    border: 1px solid var(--green-bd);
    color: var(--green-tx);
    font-size: 13.5px;
    font-weight: 500;
    display: flex; align-items: center; gap: 9px;
  }
  .fo-flash.err {
    background: var(--rose-bg);
    border-color: var(--rose-bd);
    color: var(--rose-tx);
  }

  /* Page heading */
  .fo-head-row {
    margin-top: 22px;
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
  }
  .fo-title {
    margin: 0;
    font-size: 28px;
    font-weight: 700;
    letter-spacing: -0.02em;
    line-height: 1.15;
    display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
  }
  .fo-sub {
    margin: 4px 0 0;
    font-size: 13px;
    color: var(--muted);
  }

  /* KPI Cards */
  .fo-kpis {
    margin-top: 20px;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
    gap: 14px;
  }
  .fo-kpi {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 16px 18px;
    display: flex;
    flex-direction: column;
    gap: 6px;
    transition: border-color .15s, transform .15s;
  }
  .fo-kpi:hover {
    border-color: var(--accent-border);
    transform: translateY(-1px);
  }
  .fo-kpi-top {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--muted);
  }
  .fo-kpi-ic {
    width: 30px; height: 30px; border-radius: 9px;
    background: var(--accent-soft); color: var(--accent);
    display: inline-flex; align-items: center; justify-content: center; font-size: 13px;
  }
  .fo-kpi b {
    font-size: 23px;
    font-weight: 700;
    color: var(--text);
    line-height: 1.15;
  }
  .fo-kpi small { font-size: 12px; color: var(--muted); }

  /* Controls toolbar */
  .fo-controls {
    margin-top: 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
  }
  .fo-segbar {
    display: inline-flex;
    align-items: center;
    padding: 4px;
    border-radius: 12px;
    border: 1px solid var(--border);
    background: var(--pill-bar-bg);
    overflow-x: auto;
    max-width: 100%;
    scrollbar-width: none;
  }
  .fo-segbar::-webkit-scrollbar { display: none; }
  .fo-segbar a, .fo-segbar button {
    flex: 0 0 auto;
    border: 1px solid transparent;
    background: transparent;
    color: var(--muted);
    padding: 6px 13px;
    border-radius: 8px;
    font-size: 12.5px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex; align-items: center; gap: 6px;
    white-space: nowrap;
    transition: .15s;
  }
  .fo-segbar a:hover, .fo-segbar button:hover { color: var(--text); }
  .fo-segbar a.on, .fo-segbar button.on {
    background: var(--pill-active-bg);
    color: var(--text);
    font-weight: 600;
    border-color: var(--border);
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.14);
  }
  .fo-seg-cnt {
    font-size: 10.5px;
    padding: 1px 6px;
    border-radius: 999px;
    background: var(--surface-2);
    color: var(--muted);
  }
  .fo-segbar .on .fo-seg-cnt {
    background: var(--accent-soft);
    color: var(--accent);
  }

  .fo-search {
    position: relative;
    display: flex; align-items: center;
  }
  .fo-search i {
    position: absolute; left: 11px;
    color: var(--muted); font-size: 12.5px; pointer-events: none;
  }
  .fo-search input {
    height: 36px;
    width: 245px;
    max-width: 100%;
    padding: 0 12px 0 33px;
    border-radius: 11px;
    border: 1px solid var(--border);
    background: var(--input-bg);
    color: var(--text);
    font-size: 12.5px;
    outline: none;
    transition: .15s;
  }
  .fo-search input::placeholder { color: var(--muted); }
  .fo-search input:focus {
    border-color: var(--accent-border);
    box-shadow: 0 0 0 3px var(--accent-soft);
  }

  /* Bulk selection bar */
  .fo-bulk {
    margin-top: 14px;
    display: none;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 10px 14px;
    border-radius: 12px;
    border: 1px solid var(--accent-border);
    background: var(--accent-soft);
  }
  .fo-bulk.show { display: flex; }
  .fo-bulk-left {
    display: flex; align-items: center; gap: 9px;
    font-size: 12.5px; font-weight: 500; color: var(--text);
  }
  .fo-bulk-badge {
    min-width: 22px; height: 22px; padding: 0 6px;
    border-radius: 999px;
    background: var(--accent); color: #fff;
    font-size: 11.5px; font-weight: 700;
    display: inline-flex; align-items: center; justify-content: center;
  }
  .fo-bulk-actions {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
  }

  /* Table container & generic panel */
  .fo-panel {
    margin-top: 18px;
    border-radius: 16px;
    border: 1px solid var(--border);
    background: var(--surface);
    overflow: hidden;
  }
  .fo-panel-pad { padding: 20px 22px; }
  .fo-panel-head {
    display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
    margin-bottom: 14px;
  }
  .fo-panel-head h3 { margin: 0; font-size: 15.5px; font-weight: 600; color: var(--text); }

  .fo-table-wrap { overflow-x: auto; }
  table.fo-table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
    font-size: 13px;
  }
  table.fo-table thead th {
    padding: 12px 14px;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--muted);
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
    user-select: none;
    background: var(--surface);
  }
  table.fo-table thead th.sortable { cursor: pointer; transition: color .15s; }
  table.fo-table thead th.sortable:hover { color: var(--text); }
  table.fo-table thead th.sorted { color: var(--accent); }
  table.fo-table thead th .s-ic { margin-left: 5px; font-size: 10px; opacity: .45; }
  table.fo-table thead th.sorted .s-ic { opacity: 1; color: var(--accent); }

  table.fo-table tbody td {
    padding: 13px 14px;
    border-bottom: 1px solid var(--border);
    color: var(--text-2);
    vertical-align: middle;
  }
  table.fo-table tbody tr:last-child td { border-bottom: 0; }
  table.fo-table tbody tr { transition: background-color .16s, opacity .25s; }
  table.fo-table tbody tr:hover { background: var(--surface-hover); }
  table.fo-table tbody tr.sel {
    background: var(--row-sel-bg);
    box-shadow: inset 3px 0 0 var(--accent);
  }
  table.fo-table tbody tr.fo-row-moved { opacity: 0.62; }
  table.fo-table tbody tr.fo-row-flash {
    animation: foRowFlash 1.25s ease-out;
  }
  @keyframes foRowFlash {
    0%   { background-color: rgba(255, 106, 0, 0.22); }
    100% { background-color: transparent; }
  }

  .fo-table-foot {
    padding: 12px 16px;
    border-top: 1px solid var(--border);
    display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
    font-size: 12px; color: var(--muted);
    background: var(--surface-2);
  }
  .fo-dot-sep { width: 4px; height: 4px; border-radius: 50%; background: var(--muted); display: inline-block; margin: 0 7px; opacity: .55; vertical-align: middle; }

  /* 1-Click Quick Flow Buttons */
  .fo-act-group {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 6px;
    white-space: nowrap;
  }
  .fo-qbtn {
    height: 30px;
    padding: 0 11px;
    border-radius: 9px;
    border: 1px solid transparent;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: transform .13s, filter .13s, box-shadow .13s, opacity .13s;
    white-space: nowrap;
  }
  .fo-qbtn:hover { transform: translateY(-1px); filter: brightness(1.06); }
  .fo-qbtn:active { transform: scale(.97); }
  .fo-qbtn.busy { opacity: .65; pointer-events: none; }

  .qb-confirm {
    background: linear-gradient(135deg, #ff7a18, #ff3d00);
    color: #fff;
    box-shadow: 0 4px 12px var(--accent-glow);
  }
  .qb-prepare {
    background: var(--blue-bg);
    color: var(--blue-tx);
    border-color: var(--blue-bd);
  }
  .qb-ready {
    background: var(--purp-bg);
    color: var(--purp-tx);
    border-color: var(--purp-bd);
  }
  .qb-dispatch {
    background: var(--ora-bg);
    color: var(--ora-tx);
    border-color: var(--ora-bd);
  }
  .qb-deliver {
    background: var(--green-bg);
    color: var(--green-tx);
    border-color: var(--green-bd);
  }
  .qb-restore {
    background: var(--teal-bg);
    color: var(--teal-tx);
    border-color: var(--teal-bd);
  }

  .fo-done-chip {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 0 8px;
    font-size: 12px; font-weight: 600;
    color: var(--green-tx);
  }

  .fo-ic-btn {
    width: 30px; height: 30px;
    border-radius: 8px;
    border: 1px solid var(--border);
    background: var(--surface-2);
    color: var(--muted);
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 11.5px;
    cursor: pointer;
    transition: .14s;
    flex-shrink: 0;
  }
  .fo-ic-btn:hover { color: var(--text); border-color: var(--border-strong); background: var(--surface-hover); }
  .fo-ic-btn.cancel:hover { color: var(--rose-tx); border-color: var(--rose-bd); background: var(--rose-bg); }
  .fo-ic-btn.busy { opacity: .6; pointer-events: none; }

  /* Floating Toast with Undo */
  .fo-toast {
    position: fixed;
    right: 22px;
    bottom: 22px;
    z-index: 2200;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 11px 15px;
    border-radius: 13px;
    background: #171411;
    color: #f5f2ee;
    border: 1px solid rgba(255, 122, 24, 0.35);
    box-shadow: 0 18px 42px rgba(0, 0, 0, 0.45);
    font-size: 13px;
    font-weight: 500;
    opacity: 0;
    transform: translateY(14px);
    pointer-events: none;
    transition: opacity .18s, transform .18s;
    max-width: min(92vw, 420px);
  }
  .fo-toast.show { opacity: 1; transform: translateY(0); pointer-events: auto; }
  .fo-toast.err { border-color: var(--rose-bd); background: #261216; color: #fecdd3; }
  .fo-toast-ic { color: #4ade80; font-size: 14px; flex-shrink: 0; }
  .fo-toast.err .fo-toast-ic { color: #fb7185; }
  .fo-toast-undo {
    border: 1px solid rgba(255, 138, 60, 0.5);
    background: rgba(255, 106, 0, 0.16);
    color: #ffb076;
    font-size: 11.5px;
    font-weight: 600;
    padding: 4px 10px;
    border-radius: 8px;
    cursor: pointer;
    display: inline-flex; align-items: center; gap: 5px;
    white-space: nowrap;
  }
  .fo-toast-undo:hover { background: var(--accent); color: #fff; border-color: transparent; }

  /* Custom checkbox */
  .fo-cb {
    appearance: none; -webkit-appearance: none;
    width: 17px; height: 17px; margin: 0;
    border-radius: 5px;
    border: 1.5px solid var(--border-strong);
    background: var(--input-bg);
    cursor: pointer;
    display: inline-grid; place-content: center;
    transition: .14s;
    vertical-align: middle;
  }
  .fo-cb:hover { border-color: var(--accent); }
  .fo-cb:checked {
    background: var(--accent);
    border-color: var(--accent);
    box-shadow: 0 0 10px var(--accent-glow);
  }
  .fo-cb:checked::after {
    content: "";
    width: 5px; height: 9px;
    border: solid #fff;
    border-width: 0 2.2px 2.2px 0;
    transform: rotate(45deg) translate(-1px, -1px);
  }
  .fo-cb:indeterminate {
    border-color: var(--accent);
    background: var(--accent-soft);
  }
  .fo-cb:indeterminate::after {
    content: "";
    width: 8px; height: 2px;
    background: var(--accent);
    border-radius: 1px;
  }

  /* Status Pills */
  .fo-pill {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 3.5px 10px;
    border-radius: 999px;
    font-size: 11.5px; font-weight: 600;
    white-space: nowrap;
    border: 1px solid transparent;
    line-height: 1.25;
  }
  .fo-pill svg { width: 12px; height: 12px; flex-shrink: 0; }
  .spin-dot { animation: foPulse 2s ease-in-out infinite; }
  @keyframes foPulse { 0%,100%{opacity:1} 50%{opacity:.45} }
  .st-pending   { color: var(--rose-tx);  background: var(--rose-bg);  border: 1px dashed var(--rose-bd); }
  .st-confirmed { color: var(--teal-tx);  background: var(--teal-bg);  border-color: var(--teal-bd); }
  .st-preparing { color: var(--blue-tx);  background: var(--blue-bg);  border-color: var(--blue-bd); }
  .st-ready     { color: var(--purp-tx);  background: var(--purp-bg);  border-color: var(--purp-bd); }
  .st-transit   { color: var(--ora-tx);   background: var(--ora-bg);   border-color: var(--ora-bd); box-shadow: 0 0 12px rgba(255,106,0,.16); }
  .st-done      { color: var(--green-tx); background: var(--green-bg); border-color: var(--green-bd); }
  .st-cancel    { color: var(--rose-tx);  background: var(--rose-bg);  border: 1px dashed var(--rose-bd); }
  .st-warn      { color: var(--amber-tx); background: var(--amber-bg); border-color: var(--amber-bd); }
  .st-gray      { color: var(--muted);    background: var(--surface-2); border-color: var(--border); }

  /* Buttons & form inputs */
  .fo-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px;
    border: 1px solid transparent;
    border-radius: 10px;
    padding: 9px 15px;
    font-size: 13px; font-weight: 600;
    cursor: pointer;
    transition: .15s;
    white-space: nowrap;
  }
  .fo-btn.primary {
    background: linear-gradient(135deg, #ff7a18, #ff3d00);
    color: #fff;
    box-shadow: 0 6px 18px var(--accent-glow);
  }
  .fo-btn.primary:hover { transform: translateY(-1px); filter: brightness(1.06); }
  .fo-btn.ghost {
    background: var(--surface-2);
    color: var(--text-2);
    border-color: var(--border);
  }
  .fo-btn.ghost:hover { color: var(--text); border-color: var(--border-strong); }
  .fo-btn.danger {
    background: var(--rose-bg);
    color: var(--rose-tx);
    border-color: var(--rose-bd);
  }
  .fo-btn.sm { padding: 6px 11px; font-size: 12px; border-radius: 8px; }

  .fo-input, .fo-select, .fo-textarea {
    width: 100%;
    padding: 9px 12px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--input-bg);
    color: var(--text);
    font-size: 13px;
    outline: none;
    transition: .15s;
  }
  .fo-input:focus, .fo-select:focus, .fo-textarea:focus {
    border-color: var(--accent-border);
    box-shadow: 0 0 0 3px var(--accent-soft);
  }
  .fo-select-inline {
    height: 32px;
    padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--text);
    font-size: 12px;
    outline: none;
  }
  .fo-label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: var(--muted);
    margin: 12px 0 5px;
  }
  .fo-two { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
  .fo-kv div { display: flex; gap: 10px; padding: 7px 0; border-bottom: 1px dashed var(--border); font-size: 13px; }
  .fo-kv div:last-child { border-bottom: 0; }
  .fo-kv b { min-width: 128px; color: var(--muted); font-weight: 500; flex-shrink: 0; }

  /* Modals */
  body.fo-lock { overflow: hidden; }
  .fo-modal-bg {
    position: fixed; inset: 0; z-index: 1500;
    background: rgba(8, 6, 4, 0.62);
    backdrop-filter: blur(4px);
    display: none; align-items: center; justify-content: center;
    padding: 18px;
  }
  .fo-modal-bg.open { display: flex; }
  .fo-modal {
    width: 100%; max-width: 520px; max-height: 90vh; overflow-y: auto;
    background: var(--surface);
    border: 1px solid var(--border-strong);
    border-radius: 20px;
    padding: 24px;
    box-shadow: 0 28px 70px rgba(0, 0, 0, 0.45);
    animation: foPop .16s ease-out;
  }
  .fo-modal.sm { max-width: 390px; text-align: center; }
  @keyframes foPop { from { opacity: 0; transform: scale(.95); } to { opacity: 1; transform: scale(1); } }
  .fo-modal-hd {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding-bottom: 12px; border-bottom: 1px solid var(--border); margin-bottom: 10px;
  }
  .fo-modal-hd h3 { margin: 0; font-size: 17px; }
  .lg-icon {
    width: 52px; height: 52px; border-radius: 50%; margin: 0 auto 12px;
    background: var(--rose-bg); color: var(--rose-tx); border: 1px solid var(--rose-bd);
    display: flex; align-items: center; justify-content: center; font-size: 20px;
  }
  .lg-actions { display: flex; gap: 10px; margin-top: 20px; }
  .lg-actions > * { flex: 1; }

  /* Responsive */
  @media (max-width: 860px) {
    body { padding: 8px; }
    .fo-shell { flex-direction: column; border-radius: 16px; min-height: calc(100vh - 16px); }
    .fo-dock {
      width: 100%;
      flex-direction: row;
      justify-content: space-between;
      padding: 10px 14px;
      border-right: 0;
      border-bottom: 1px solid var(--border);
    }
    .fo-brand-box { margin-bottom: 0; width: 38px; height: 38px; }
    .fo-dock-nav { flex-direction: row; width: auto; gap: 4px; }
    .fo-dock-btn { width: 38px; height: 38px; font-size: 15px; }
    .fo-dock-btn.on::before { left: 50%; top: auto; bottom: -10px; transform: translateX(-50%); width: 18px; height: 3px; border-radius: 4px 4px 0 0; }
    .fo-dock-bottom { margin-top: 0; padding-top: 0; flex-direction: row; gap: 4px; }
    .fo-main { padding: 16px 14px 22px; }
    .fo-top-brand span { display: none; }
    .fo-top-links { display: none; }
    .fo-two { grid-template-columns: 1fr; }
    .fo-search input { width: 100%; min-width: 200px; }
  }
</style>
</head>
<body data-page="<?= e($active) ?>">
<div class="fo-shell">
  <!-- Left Navigation Dock -->
  <aside class="fo-dock" aria-label="Admin Navigation Dock">
    <a href="index.php" class="fo-brand-box" aria-label="FoodOrder Admin">
      <i class="fa-solid fa-utensils"></i>
      <span class="fo-tip">FoodOrder Suite</span>
    </a>

    <nav class="fo-dock-nav">
      <?php foreach ($dock as $item): $isOn = ($active === $item['id']); ?>
        <a href="<?= e($item['href']) ?>" class="fo-dock-btn <?= $isOn ? 'on' : '' ?>" aria-label="<?= e($item['label']) ?>">
          <i class="fa-solid <?= e($item['icon']) ?>"></i>
          <?php if ($item['id'] === 'orders'): ?>
            <span class="fo-dock-dot" data-dock-dot="orders" <?= ($item['dot'] && !$isOn) ? '' : 'hidden' ?>></span>
          <?php elseif ($item['dot'] && !$isOn): ?>
            <span class="fo-dock-dot"></span>
          <?php endif; ?>
          <span class="fo-tip"><?= e($item['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="fo-dock-bottom">
      <button type="button" class="fo-dock-btn" data-theme-toggle aria-label="Toggle theme">
        <i class="fa-solid fa-sun theme-ic"></i>
        <span class="fo-tip">Toggle Light/Dark</span>
      </button>
      <a href="../index.php" class="fo-dock-btn" aria-label="View Storefront">
        <i class="fa-solid fa-arrow-up-right-from-square"></i>
        <span class="fo-tip">View Storefront</span>
      </a>
      <a href="logout.php" class="fo-dock-btn" data-logout="1" aria-label="Logout">
        <i class="fa-solid fa-right-from-bracket"></i>
        <span class="fo-tip">Logout</span>
      </a>
    </div>
  </aside>

  <!-- Main Workspace -->
  <main class="fo-main">
    <header class="fo-topbar">
      <div class="fo-top-brand">
        <span class="fo-live-dot"></span>
        <strong>FoodOrder Platform</strong>
        <span>Dhaka Kitchen &amp; Dispatch Hub</span>
      </div>

      <div class="fo-top-right">
        <nav class="fo-top-links">
          <a href="index.php" class="<?= $active === 'index' ? 'on' : '' ?>">Overview</a>
          <a href="orders.php" class="<?= $active === 'orders' ? 'on' : '' ?>">Orders</a>
          <a href="foods.php" class="<?= $active === 'foods' ? 'on' : '' ?>">Menu &amp; Discounts</a>
        </nav>

        <button type="button" class="fo-chip-btn" data-theme-toggle>
          <i class="fa-solid fa-sun theme-ic"></i>
          <span class="theme-lbl">Light mode</span>
        </button>

        <a href="../index.php" class="fo-cta-pill">
          <span>View Site</span>
          <i class="fa-solid fa-arrow-up-right-from-square" style="font-size:10px"></i>
        </a>

        <a href="logout.php" class="fo-chip-btn" data-logout="1" title="<?= e($adminName) ?>">
          <i class="fa-solid fa-right-from-bracket"></i>
          <span>Logout</span>
        </a>
      </div>
    </header>

    <?php if (!empty($_SESSION['flash'])): ?>
      <div class="fo-flash"><i class="fa-solid fa-circle-check"></i><span><?= e($_SESSION['flash']) ?></span></div>
      <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_err'])): ?>
      <div class="fo-flash err"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($_SESSION['flash_err']) ?></span></div>
      <?php unset($_SESSION['flash_err']); ?>
    <?php endif; ?>
<?php }

function admin_foot(): void { ?>
    <footer style="margin-top:auto;padding-top:24px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;font-size:11.5px;color:var(--muted)">
      <span>FoodOrder Admin &middot; Asia/Dhaka &middot; &copy; <?= date('Y') ?></span>
      <span>Logged in as <strong style="color:var(--text-2)"><?= e($_SESSION['full_name'] ?? 'Admin') ?></strong></span>
    </footer>
  </main>
</div>

<!-- Floating Toast for Instant Status Updates & Undo -->
<div class="fo-toast" id="foToast" role="status" aria-live="polite">
  <i class="fa-solid fa-circle-check fo-toast-ic" id="foToastIc"></i>
  <span id="foToastMsg"></span>
  <button type="button" class="fo-toast-undo" id="foToastUndo" hidden>
    <i class="fa-solid fa-rotate-left"></i> Undo
  </button>
</div>

<!-- Cancel Order Confirmation Modal -->
<div class="fo-modal-bg" id="cancelOrderModal" style="z-index:2050" aria-hidden="true">
  <div class="fo-modal sm" role="dialog" aria-modal="true" aria-labelledby="cancelOrderTitle">
    <div class="lg-icon"><i class="fa-solid fa-ban"></i></div>
    <h3 id="cancelOrderTitle" style="margin:0 0 6px;font-size:18px">Cancel Order?</h3>
    <p id="cancelOrderText" style="margin:0;font-size:13px;color:var(--muted);line-height:1.5">This will mark the order as cancelled on the customer tracker.</p>
    <div class="lg-actions">
      <button type="button" class="fo-btn ghost" id="cancelOrderNo">Keep Order</button>
      <button type="button" class="fo-btn" id="cancelOrderYes" style="background:#dc2626;color:#fff">Yes, Cancel</button>
    </div>
  </div>
</div>

<!-- Logout Confirmation Modal -->
<div class="fo-modal-bg" id="logoutModal" style="z-index:2000" aria-hidden="true">
  <div class="fo-modal sm" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
    <div class="lg-icon"><i class="fa-solid fa-right-from-bracket"></i></div>
    <h3 id="logoutTitle" style="margin:0 0 6px;font-size:18px">Confirm Logout</h3>
    <p style="margin:0;font-size:13px;color:var(--muted);line-height:1.5">Are you sure you want to log out of the FoodOrder Admin Panel?</p>
    <div class="lg-actions">
      <button type="button" class="fo-btn ghost" id="logoutCancel">Cancel</button>
      <a href="logout.php" class="fo-btn" id="logoutConfirm" style="background:#dc2626;color:#fff">Yes, Logout</a>
    </div>
  </div>
</div>

<script>
(function(){
  // Theme Toggle (dark <-> light)
  function syncThemeUI(){
    var t = document.documentElement.getAttribute('data-theme') || 'dark';
    var isDark = (t === 'dark');
    [].slice.call(document.querySelectorAll('.theme-ic')).forEach(function(ic){
      ic.className = 'fa-solid ' + (isDark ? 'fa-sun' : 'fa-moon') + ' theme-ic';
    });
    [].slice.call(document.querySelectorAll('.theme-lbl')).forEach(function(el){
      el.textContent = isDark ? 'Light mode' : 'Dark mode';
    });
  }
  syncThemeUI();
  [].slice.call(document.querySelectorAll('[data-theme-toggle]')).forEach(function(btn){
    btn.addEventListener('click', function(){
      var cur = document.documentElement.getAttribute('data-theme') || 'dark';
      var next = (cur === 'dark') ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('fo_admin_theme', next); } catch (e) {}
      syncThemeUI();
    });
  });

  // Logout confirmation modal
  var lgModal   = document.getElementById('logoutModal');
  var lgCancel  = document.getElementById('logoutCancel');
  var lgConfirm = document.getElementById('logoutConfirm');

  function closeModal(m){
    if (!m) return;
    m.classList.remove('open');
    m.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('fo-lock');
  }
  function openModal(m){
    if (!m) return;
    m.classList.add('open');
    m.setAttribute('aria-hidden', 'false');
    document.body.classList.add('fo-lock');
  }

  document.addEventListener('click', function(ev){
    var lnk = ev.target.closest('a[data-logout], a[href$="logout.php"]');
    if (!lnk || lnk.id === 'logoutConfirm' || lnk.hasAttribute('data-no-confirm')) return;
    ev.preventDefault();
    if (lgConfirm) lgConfirm.setAttribute('href', lnk.getAttribute('href'));
    openModal(lgModal);
  });
  if (lgCancel) lgCancel.addEventListener('click', function(){ closeModal(lgModal); });
  if (lgModal) lgModal.addEventListener('click', function(ev){ if (ev.target === lgModal) closeModal(lgModal); });

  // Global Escape handler
  document.addEventListener('keydown', function(ev){
    if (ev.key !== 'Escape') return;
    [].slice.call(document.querySelectorAll('.fo-modal-bg.open')).forEach(closeModal);
  });

  /* ---------- Global 1-Click Order Status Flow (AJAX + Toast + Undo) ---------- */
  var csrfMeta    = document.querySelector('meta[name="fo-csrf"]');
  var csrfToken   = csrfMeta ? csrfMeta.getAttribute('content') : '';
  var toastEl     = document.getElementById('foToast');
  var toastIc     = document.getElementById('foToastIc');
  var toastMsg    = document.getElementById('foToastMsg');
  var toastUndo   = document.getElementById('foToastUndo');
  var toastTimer  = null;
  var undoPayload = null;

  var cModal = document.getElementById('cancelOrderModal');
  var cText  = document.getElementById('cancelOrderText');
  var cNo    = document.getElementById('cancelOrderNo');
  var cYes   = document.getElementById('cancelOrderYes');
  var pendingCancel = null;

  function showToast(msg, isErr, undoInfo){
    if (!toastEl || !toastMsg) return;
    clearTimeout(toastTimer);
    toastEl.classList.toggle('err', !!isErr);
    if (toastIc) {
      toastIc.className = 'fa-solid ' + (isErr ? 'fa-circle-exclamation' : 'fa-circle-check') + ' fo-toast-ic';
    }
    toastMsg.textContent = msg;
    undoPayload = undoInfo || null;
    if (toastUndo) toastUndo.hidden = !undoPayload;
    toastEl.classList.add('show');
    toastTimer = setTimeout(function(){
      toastEl.classList.remove('show');
    }, undoPayload ? 6000 : 3500);
  }

  function applyCounts(counts, revenueHtml){
    if (counts) {
      var map = {
        'All': counts.all,
        'Active': counts.active,
        'Delivered': counts.delivered,
        'Cancelled': counts.cancelled
      };
      if (counts.statuses) {
        Object.keys(counts.statuses).forEach(function(k){ map[k] = counts.statuses[k]; });
      }
      [].slice.call(document.querySelectorAll('[data-status-count]')).forEach(function(el){
        var k = el.getAttribute('data-status-count');
        if (typeof map[k] !== 'undefined') el.textContent = map[k];
      });
      var footAct = document.querySelector('[data-foot="active"]');
      var footDel = document.querySelector('[data-foot="delivered"]');
      var footCan = document.querySelector('[data-foot="cancelled"]');
      if (footAct) footAct.textContent = counts.active;
      if (footDel) footDel.textContent = counts.delivered;
      if (footCan) footCan.textContent = counts.cancelled;

      var kpiAct = document.querySelector('[data-kpi="active"]');
      var kpiDel = document.querySelector('[data-kpi="delivered"]');
      if (kpiAct) kpiAct.textContent = counts.active;
      if (kpiDel) kpiDel.textContent = counts.delivered + ' delivered orders';

      var dot = document.querySelector('[data-dock-dot="orders"]');
      if (dot && document.body.getAttribute('data-page') !== 'orders') {
        dot.hidden = !(counts.active > 0);
      }
    }
    if (typeof revenueHtml === 'string') {
      var kpiRev = document.querySelector('[data-kpi="revenue"]');
      if (kpiRev) kpiRev.innerHTML = revenueHtml;
    }
  }

  function sendStatus(id, newStatus, code, triggerBtn, isUndo){
    if (!id || !newStatus) return;
    if (triggerBtn) {
      triggerBtn.classList.add('busy');
      var ic = triggerBtn.querySelector('i');
      if (ic) ic.className = 'fa-solid fa-circle-notch fa-spin';
    }

    var body = new URLSearchParams();
    body.append('csrf', csrfToken);
    body.append('id', String(id));
    body.append('status', newStatus);

    fetch('order_status_ajax.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString(),
      cache: 'no-store'
    })
    .then(function(r){ return r.json(); })
    .then(function(d){
      if (!d || !d.ok) {
        showToast((d && d.msg) ? d.msg : 'Failed to update order status.', true);
        if (triggerBtn) triggerBtn.classList.remove('busy');
        return;
      }

      var tr = document.querySelector('tr[data-order-id="' + d.id + '"]');
      if (tr) {
        var keepExact = (tr.getAttribute('data-status-case') === 'exact');
        tr.dataset.status = keepExact ? d.status : d.status.toLowerCase();
        tr.dataset.pay    = (d.payment_status || 'Unpaid').toLowerCase();
        if (typeof tr.dataset.textBase === 'string') {
          tr.dataset.text = tr.dataset.textBase + ' ' + d.status.toLowerCase();
        }

        var stCell = tr.querySelector('.col-status');
        if (stCell) stCell.innerHTML = d.status_badge_html;

        var paySlot = tr.querySelector('.pay-badge-slot');
        if (paySlot) paySlot.innerHTML = d.payment_badge_html;

        var actCell = tr.querySelector('.col-action');
        if (actCell) actCell.innerHTML = d.action_html;

        // Highlight updated row
        tr.classList.remove('fo-row-flash');
        void tr.offsetWidth;
        tr.classList.add('fo-row-flash');

        // Soft-dim row if it no longer matches the currently selected status tab
        var tbl = tr.closest('table');
        var curTab = tbl ? (tbl.getAttribute('data-active-tab') || 'All') : 'All';
        var matchesTab = true;
        if (curTab === 'Active') {
          matchesTab = (d.status !== 'Delivered' && d.status !== 'Cancelled');
        } else if (curTab !== 'All') {
          matchesTab = (d.status.toLowerCase() === curTab.toLowerCase());
        }
        tr.classList.toggle('fo-row-moved', !matchesTab);
      }

      applyCounts(d.counts, d.revenue_html);

      var label = isUndo
        ? (d.code + ' reverted to ' + d.status)
        : (d.code + ' → ' + d.status);
      if (!isUndo && d.status === 'Delivered' && d.payment_status === 'Paid') {
        label += ' · Paid';
      }

      var undoObj = (!isUndo && d.prev_status && d.prev_status !== d.status)
        ? { id: d.id, status: d.prev_status, code: d.code }
        : null;
      showToast(label, false, undoObj);
    })
    .catch(function(){
      showToast('Network error while updating order status.', true);
      if (triggerBtn) triggerBtn.classList.remove('busy');
    });
  }

  document.addEventListener('click', function(ev){
    var nextBtn = ev.target.closest('[data-flow-next]');
    if (nextBtn) {
      ev.preventDefault();
      sendStatus(
        nextBtn.getAttribute('data-order-id'),
        nextBtn.getAttribute('data-flow-next'),
        nextBtn.getAttribute('data-order-code'),
        nextBtn,
        false
      );
      return;
    }

    var prevBtn = ev.target.closest('[data-flow-prev]');
    if (prevBtn) {
      ev.preventDefault();
      sendStatus(
        prevBtn.getAttribute('data-order-id'),
        prevBtn.getAttribute('data-flow-prev'),
        prevBtn.getAttribute('data-order-code'),
        prevBtn,
        true
      );
      return;
    }

    var cancelBtn = ev.target.closest('[data-flow-cancel]');
    if (cancelBtn) {
      ev.preventDefault();
      pendingCancel = {
        id: cancelBtn.getAttribute('data-order-id'),
        code: cancelBtn.getAttribute('data-order-code'),
        btn: cancelBtn
      };
      if (cText) cText.textContent = 'Cancel order ' + pendingCancel.code + '? You can restore it or click Undo right after.';
      openModal(cModal);
    }
  });

  if (cNo) cNo.addEventListener('click', function(){ pendingCancel = null; closeModal(cModal); });
  if (cModal) cModal.addEventListener('click', function(ev){ if (ev.target === cModal) { pendingCancel = null; closeModal(cModal); } });
  if (cYes) cYes.addEventListener('click', function(){
    if (!pendingCancel) return;
    var p = pendingCancel;
    pendingCancel = null;
    closeModal(cModal);
    sendStatus(p.id, 'Cancelled', p.code, p.btn, false);
  });

  if (toastUndo) toastUndo.addEventListener('click', function(){
    if (!undoPayload) return;
    var u = undoPayload;
    undoPayload = null;
    if (toastEl) toastEl.classList.remove('show');
    sendStatus(u.id, u.status, u.code, null, true);
  });
})();
</script>
</body>
</html>
<?php }