<?php
require_once __DIR__ . '/includes/db_connect.php';

function tk($n) {
    return '&#2547; ' . number_format((float)$n, 2);
}
function site_has_col($pdo, $table, $col) {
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
function site_has_table($pdo, $table) {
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
function discount_price($price, $disc) {
    $price = (float)$price;
    $disc  = max(0, min(90, (int)$disc));
    if ($disc <= 0) return round($price, 2);
    return round($price * (100 - $disc) / 100, 2);
}
function fav_ids($pdo) {
    static $map = null;
    if ($map !== null) return $map;
    $map = [];
    if (!isset($_SESSION['user_id']) || !$pdo || !site_has_table($pdo, 'favorites')) {
        return $map;
    }
    $st = $pdo->prepare("SELECT food_id FROM favorites WHERE user_id = ?");
    $st->execute([(int)$_SESSION['user_id']]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $fid) {
        $map[(int)$fid] = true;
    }
    return $map;
}
function fav_count($pdo) {
    if (!isset($_SESSION['user_id']) || !$pdo || !site_has_table($pdo, 'favorites')) return 0;
    $st = $pdo->prepare("
        SELECT COUNT(*) FROM favorites fav
        INNER JOIN foods f ON f.id = fav.food_id AND f.active = 'Yes'
        WHERE fav.user_id = ?
    ");
    $st->execute([(int)$_SESSION['user_id']]);
    return (int)$st->fetchColumn();
}
function review_stats($pdo) {
    static $stats = null;
    if ($stats !== null) return $stats;
    $stats = [];
    if (!$pdo || !site_has_table($pdo, 'food_reviews')) return $stats;
    $rows = $pdo->query("SELECT food_id, ROUND(AVG(rating), 1) AS avg_r, COUNT(*) AS cnt FROM food_reviews GROUP BY food_id")->fetchAll();
    foreach ($rows as $r) {
        $stats[(int)$r['food_id']] = ['avg' => (float)$r['avg_r'], 'cnt' => (int)$r['cnt']];
    }
    return $stats;
}
function cat_emoji($title) {
    $t = strtolower((string)$title);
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
function has_food_photo($img) {
    $img = trim((string)$img);
    return $img !== '' && is_file(__DIR__ . '/img/food/' . $img);
}
function food_img($f) {
    $img = trim((string)($f['image_name'] ?? ''));
    $title = e($f['title'] ?? 'Food');
    if (has_food_photo($img)) {
        return '<img src="img/food/' . e($img) . '" alt="' . $title . '" loading="lazy">';
    }
    $emoji = cat_emoji($f['cat'] ?? $f['title'] ?? '');
    return '<div class="ph" style="background:linear-gradient(135deg,#fff3e8,#f5ebe2)"><span>' . $emoji . '</span></div>';
}
function food_card($f, $i = 0) {
    $db = $GLOBALS['pdo'] ?? null;
    $favs = fav_ids($db);
    $rStats = review_stats($db);

    $text      = strtolower(($f['title'] ?? '') . ' ' . ($f['description'] ?? '') . ' ' . ($f['cat'] ?? ''));
    $id        = (int)$f['id'];
    $origPrice = (float)$f['price'];
    $disc      = max(0, min(90, (int)($f['discount_percent'] ?? 0)));
    $final     = discount_price($origPrice, $disc);
    $rating    = isset($rStats[$id]) ? $rStats[$id]['avg'] : (float)($f['rating'] ?? 0);
    $revCnt    = isset($rStats[$id]) ? $rStats[$id]['cnt'] : 0;
    $isFav     = !empty($favs[$id]);

    ob_start(); ?>
    <article class="food"
             data-id="<?= $id ?>"
             data-price="<?= $final ?>"
             data-orig-price="<?= $origPrice ?>"
             data-discount="<?= $disc ?>"
             data-fav="<?= $isFav ? 1 : 0 ?>"
             data-i="<?= (int)$i ?>"
             data-text="<?= e($text) ?>">
      <div class="pic">
        <?= food_img($f) ?>
        <?php if ($disc > 0): ?>
          <span class="fo-card-disc"><?= $disc ?>% OFF</span>
        <?php endif; ?>
        <?php if ($rating > 0): ?>
          <span class="fo-card-rate"><i class="fa-solid fa-star"></i> <?= number_format($rating, 1) ?><?= $revCnt > 0 ? ' <small>(' . $revCnt . ')</small>' : '' ?></span>
        <?php endif; ?>
        <button type="button" class="fav-btn <?= $isFav ? 'on' : '' ?>" data-id="<?= $id ?>" aria-label="<?= $isFav ? 'Remove from favourites' : 'Save to favourites' ?>" title="<?= $isFav ? 'Remove from favourites' : 'Save to favourites' ?>">
          <i class="<?= $isFav ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
        </button>
      </div>
      <div class="body">
        <?php if (!empty($f['cat'])): ?><span class="tag"><?= e($f['cat']) ?></span><?php endif; ?>
        <h3><?= e($f['title']) ?></h3>
        <div class="desc"><?= e($f['description'] ?? '') ?></div>
        <div class="row">
          <div class="price-wrap">
            <span class="price"><?= tk($final) ?></span>
            <?php if ($disc > 0): ?>
              <del class="price-old"><?= tk($origPrice) ?></del>
            <?php endif; ?>
          </div>
          <div class="act-mini">
            <div class="qty">
              <button type="button" class="minus" aria-label="Less">&minus;</button>
              <span class="qv">1</span>
              <button type="button" class="plus" aria-label="More">+</button>
            </div>
            <button type="button" class="add"><i class="fa-solid fa-plus"></i> Add</button>
          </div>
        </div>
      </div>
    </article>
    <?php return ob_get_clean();
}
function cart_get() {
    if (!isset($_SESSION['cart_map']) || !is_array($_SESSION['cart_map'])) $_SESSION['cart_map'] = [];
    return $_SESSION['cart_map'];
}
function cart_save($cart) { $_SESSION['cart_map'] = $cart; }
function cart_count() {
    $sum = 0;
    foreach (cart_get() as $qty) $sum += max(0, (int)$qty);
    return $sum;
}
function cart_details($pdo) {
    $cart = cart_get();
    $empty = ['items' => [], 'count' => 0, 'subtotal_orig' => 0.0, 'savings' => 0.0, 'total' => 0.0];
    if (!$cart) return $empty;

    $ids = array_values(array_filter(array_map('intval', array_keys($cart)), fn($v) => $v > 0));
    if (!$ids) return $empty;

    $hasDisc = site_has_col($pdo, 'foods', 'discount_percent');
    $discCol = $hasDisc ? 'f.discount_percent' : '0 AS discount_percent';

    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT f.id, f.title, f.price, $discCol, f.image_name, f.category_id, c.title AS cat
                         FROM foods f LEFT JOIN categories c ON c.id = f.category_id
                         WHERE f.id IN ($in) AND f.active = 'Yes'");
    $st->execute($ids);

    $items = []; $count = 0; $subtotalOrig = 0.0; $total = 0.0;
    foreach ($st->fetchAll() as $row) {
        $qty       = max(1, (int)($cart[(int)$row['id']] ?? 1));
        $origPrice = (float)$row['price'];
        $disc      = max(0, min(90, (int)($row['discount_percent'] ?? 0)));
        $unitFinal = discount_price($origPrice, $disc);
        $lineOrig  = round($origPrice * $qty, 2);
        $lineFinal = round($unitFinal * $qty, 2);

        $row['orig_price']       = $origPrice;
        $row['discount_percent'] = $disc;
        $row['price']            = $unitFinal;
        $row['qty']              = $qty;
        $row['line_orig']        = $lineOrig;
        $row['line']             = $lineFinal;
        $row['line_savings']     = round($lineOrig - $lineFinal, 2);

        $items[]       = $row;
        $count        += $qty;
        $subtotalOrig += $lineOrig;
        $total        += $lineFinal;
    }

    return [
        'items'         => $items,
        'count'         => $count,
        'subtotal_orig' => round($subtotalOrig, 2),
        'savings'       => round($subtotalOrig - $total, 2),
        'total'         => round($total, 2),
    ];
}
function is_site_admin($pdo) {
    static $isAdmin = null;
    if ($isAdmin !== null) return $isAdmin;
    $isAdmin = false;
    if (!isset($_SESSION['user_id']) || !$pdo) return false;
    try {
        $st = $pdo->prepare("SELECT user_type FROM users WHERE id = ? LIMIT 1");
        $st->execute([(int)$_SESSION['user_id']]);
        $isAdmin = (strtolower(trim((string)$st->fetchColumn())) === 'admin');
    } catch (Throwable $ex) {}
    return $isAdmin;
}
function site_head($title = 'Food Order', $active = '') {
    $db     = $GLOBALS['pdo'] ?? null;
    $cnt    = cart_count();
    $fCnt   = fav_count($db);
    $logged = isset($_SESSION['user_id']);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="fo-csrf" content="<?= e(csrf_token()) ?>">
  <title><?= e($title) ?> &middot; FoodOrder</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="css/site.css">
  <style>
    .food{min-width:0}
    .food .pic{position:relative;aspect-ratio:4/3;overflow:hidden;background:#f3ece6}
    .food .pic img{width:100%;height:100%;object-fit:cover;transition:.4s}
    .food:hover .pic img{transform:scale(1.06)}
    .fo-card-disc,.fo-card-rate{
      position:absolute;top:10px;z-index:2;
      font-size:11px;font-weight:700;line-height:1;
      padding:5px 9px;border-radius:999px;
      box-shadow:0 4px 12px rgba(0,0,0,.18);
    }
    .fo-card-disc{left:10px;background:var(--o2);color:#fff}
    .fo-card-rate{right:10px;background:rgba(255,255,255,.95);color:#222;display:inline-flex;align-items:center;gap:4px}
    .fo-card-rate i{color:#f59e0b;font-size:10px}
    .fo-card-rate small{color:#777;font-weight:500}
    .fav-btn{
      position:absolute;right:9px;bottom:9px;z-index:3;
      width:34px;height:34px;border-radius:50%;border:0;
      background:rgba(255,255,255,.95);color:#6b625b;
      box-shadow:0 4px 12px rgba(0,0,0,.18);cursor:pointer;
      display:inline-flex;align-items:center;justify-content:center;font-size:15px;
      transition:.15s;
    }
    .fav-btn:hover{transform:scale(1.08);color:#e11d48}
    .fav-btn.on{color:#e11d48}
    .food .body{padding:14px 16px 16px;display:flex;flex-direction:column;flex:1;gap:6px}
    .food .tag{align-self:flex-start;font-size:11px;font-weight:600;color:var(--o2);background:#fff0e5;padding:3px 9px;border-radius:999px}
    .food .body h3{font-size:16px;color:var(--txt)}
    .food .desc{font-size:13px;color:var(--mut);line-height:1.45;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:38px}
    .food .row{margin-top:auto;padding-top:8px;display:flex;flex-direction:column;gap:10px}
    .price-wrap{display:flex;align-items:baseline;flex-wrap:wrap;gap:6px}
    .food .price{margin:0;font-size:18px;font-weight:700;color:var(--o2)}
    .price-old{font-size:12.5px;color:#999;text-decoration:line-through;font-weight:500}
    .act-mini{display:flex;gap:8px;align-items:center}
    .act-mini .add{flex:1}
    .food .add{
      display:inline-flex;align-items:center;justify-content:center;gap:6px;
      white-space:nowrap;height:auto;min-height:37px;padding:8px 12px
    }
    .food .qty{flex-shrink:0}
    .features-strip{background:#fff;border-bottom:1px solid var(--line);padding:20px 0}
    .features-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px}
    .feat{display:flex;align-items:center;gap:12px}
    .feat .fi{width:44px;height:44px;border-radius:12px;background:#fff0e5;color:var(--o);display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
    .feat b{display:block;font-size:14px}
    .feat small{color:var(--mut);font-size:12px}
    .contact-grid{display:grid;grid-template-columns:1fr 1.3fr;gap:26px;padding:44px 0 68px;align-items:start}
    .info-card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px;display:flex;flex-direction:column;gap:18px}
    .c-row{display:flex;gap:14px;align-items:flex-start}
    .c-row .ic{width:44px;height:44px;border-radius:12px;background:#fff0e5;color:var(--o);display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
    .c-row h4{margin:0 0 2px;font-size:14px}
    .c-row p{margin:0;font-size:13px;color:var(--mut);line-height:1.5}
    .c-form{background:#fff;border:1px solid var(--line);border-radius:18px;padding:26px}
    .c-form label{display:block;font-size:13px;font-weight:600;margin:12px 0 5px}
    .c-form input,.c-form textarea,.c-form select{width:100%;padding:12px 14px;border:1.5px solid #e4dbd3;border-radius:12px;font-size:14px;font-family:inherit;outline:none;background:#fff}
    .c-form input:focus,.c-form textarea:focus,.c-form select:focus{border-color:var(--o)}
    .c-form textarea{min-height:130px;resize:vertical}
    .c-two{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .alert{padding:12px 16px;border-radius:12px;margin-bottom:14px;font-size:14px;font-weight:500}
    .alert.ok{background:#e7f7ec;color:#146c36;border:1px solid #bce5c8}
    .alert.err{background:#fdeceb;color:#a6261d;border:1px solid #f5c2be}
    .cart-link-pill{display:inline-flex;align-items:center;gap:6px;background:var(--o);color:#fff!important;padding:7px 14px;border-radius:999px;font-weight:600;font-size:13px}
    .fav-nav-badge{display:inline-flex;align-items:center;justify-content:center;min-width:17px;height:17px;padding:0 5px;border-radius:999px;background:#e11d48;color:#fff;font-size:10px;font-weight:700;margin-left:3px}
    .fav-nav-badge:empty{display:none}
    .nav .admin-pill{display:inline-flex;align-items:center;gap:6px;width:fit-content;background:#181512;color:#fff!important;padding:6px 13px;border-radius:999px;font-weight:600;font-size:12.5px;white-space:nowrap}
    .nav .admin-pill:hover{background:var(--o2);color:#fff!important}

    /* Logout confirmation modal */
    body.lg-lock{overflow:hidden}
    .lg-backdrop{position:fixed;inset:0;z-index:2000;background:rgba(10,8,6,.55);display:none;align-items:center;justify-content:center;padding:18px}
    .lg-backdrop.open{display:flex}
    .lg-modal{width:100%;max-width:390px;background:#fff;border-radius:20px;padding:26px 24px 22px;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.3);animation:lgPop .16s ease-out}
    @keyframes lgPop{from{opacity:0;transform:scale(.94)}to{opacity:1;transform:scale(1)}}
    .lg-icon{width:54px;height:54px;border-radius:50%;margin:0 auto 12px;background:#fdeceb;color:#dc2626;display:flex;align-items:center;justify-content:center;font-size:22px}
    .lg-modal h3{margin:0 0 6px;font-size:19px;color:#1f1a17}
    .lg-modal p{margin:0 0 20px;font-size:13.5px;color:#6d645d;line-height:1.5}
    .lg-actions{display:flex;gap:10px}
    .lg-actions button,.lg-actions a{flex:1;padding:11px 14px;border-radius:12px;font:inherit;font-size:14px;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;border:0}
    .lg-cancel{background:#f3ede7;color:#3d3530}
    .lg-cancel:hover{background:#e7ded6}
    .lg-confirm{background:#dc2626;color:#fff}
    .lg-confirm:hover{background:#b91c1c}

    @media(max-width:820px){.contact-grid,.c-two{grid-template-columns:1fr}}
    @media(max-width:480px){
      .grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
      .food .body{padding:10px 10px 12px;gap:5px}
      .food .tag{font-size:10px;padding:2px 8px}
      .food .body h3{font-size:14px;line-height:1.3;margin:0}
      .food .desc{display:none}
      .food .row{padding-top:4px;gap:8px}
      .food .price{font-size:15px}
      .price-old{font-size:11px}
      .act-mini{flex-direction:column;align-items:stretch;gap:7px}
      .act-mini .qty{width:100%;justify-content:space-between}
      .act-mini .qty button{flex:1;height:32px;min-width:0}
      .act-mini .add{flex:none;width:100%;min-height:36px;font-size:13px}
      .food .pic .fo-card-disc,.food .pic .fo-card-rate{top:7px;font-size:10px;padding:4px 7px}
      .food .pic .fo-card-disc{left:7px}
      .food .pic .fo-card-rate{right:7px}
      .fav-btn{width:30px;height:30px;font-size:13px;right:7px;bottom:7px}
    }
  </style>
</head>
<body>
<header class="nav-bar">
  <div class="wrap">
    <a class="brand" href="index.php"><i class="fa-solid fa-utensils"></i> Food<span>Order</span></a>
    <button class="burger" id="navToggle" type="button" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
    <nav class="nav" id="navMenu">
      <a href="index.php" class="lnk <?= $active === 'home' ? 'on' : '' ?>">Home</a>
      <a href="foods.php" class="lnk <?= $active === 'menu' ? 'on' : '' ?>">Foods</a>
      <a href="favorites.php" class="lnk <?= $active === 'favorites' ? 'on' : '' ?>"><i class="fa-regular fa-heart"></i> Saved<span class="fav-nav-badge" id="favBadge"><?= $fCnt > 0 ? $fCnt : '' ?></span></a>
      <a href="contact.php" class="lnk <?= $active === 'contact' ? 'on' : '' ?>">Contact</a>
      <?php if ($logged): ?>
        <?php if (is_site_admin($db)): ?>
          <a href="<?= e(is_file(__DIR__ . '/admin/index.php') ? 'admin/index.php' : 'admin/orders.php') ?>" class="lnk admin-pill">
            <i class="fa-solid fa-user-shield"></i> Admin Panel
          </a>
        <?php endif; ?>
        <a href="my_orders.php" class="lnk <?= $active === 'orders' ? 'on' : '' ?>">My Orders</a>
        <a href="logout.php" class="lnk" data-logout="1">Logout</a>
      <?php else: ?>
        <a href="login.php" class="lnk">Login</a>
      <?php endif; ?>
      <a href="cart.php" class="cart-link-pill <?= $active === 'cart' ? 'on' : '' ?>">
        <i class="fa-solid fa-cart-shopping"></i> <span id="cartBadge"><?= $cnt ?></span>
      </a>
    </nav>
  </div>
</header>
<?php
}
function site_foot() { ?>
<footer class="foot">
  <div class="wrap">
    <div class="cols">
      <div>
        <h4><i class="fa-solid fa-utensils" style="color:var(--o)"></i> FoodOrder</h4>
        <p>Fresh burgers, pizzas, biryani, Bangladeshi specials and drinks delivered hot right to your doorstep.</p>
      </div>
      <div>
        <h4>Quick Links</h4>
        <a href="index.php">Home</a>
        <a href="foods.php">Full Menu</a>
        <a href="favorites.php">Saved Favourites</a>
        <a href="cart.php">Your Cart</a>
        <a href="contact.php">Contact Us</a>
      </div>
      <div>
        <h4>Reach Us</h4>
        <p>Dhaka, Bangladesh<br>Daily: 10:00 AM – 11:00 PM<br>Phone: +880 1XXX-XXXXXX</p>
      </div>
    </div>
    <div class="copy">&copy; <?= date('Y') ?> FoodOrder. All rights reserved.</div>
  </div>
</footer>
<div id="toast"></div>
<div class="lg-backdrop" id="logoutModal" aria-hidden="true">
  <div class="lg-modal" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
    <div class="lg-icon"><i class="fa-solid fa-right-from-bracket"></i></div>
    <h3 id="logoutTitle">Confirm Logout</h3>
    <p>Are you sure you want to log out of your account?</p>
    <div class="lg-actions">
      <button type="button" class="lg-cancel" id="logoutCancel">Cancel</button>
      <a href="logout.php" class="lg-confirm" id="logoutConfirm">Yes, Logout</a>
    </div>
  </div>
</div>
<script>
function csrfToken(){var m=document.querySelector('meta[name="fo-csrf"]');return m?m.content:'';}
function money(n){return '\u09F3 ' + Number(n || 0).toFixed(2);}
function setBadge(n){var b=document.getElementById('cartBadge');if(b)b.textContent=n;}
function setFavBadge(n){var b=document.getElementById('favBadge');if(b)b.textContent=n>0?String(n):'';}
function toast(msg,err){
  var t=document.getElementById('toast');if(!t)return;
  t.textContent=msg;t.className='show'+(err?' bad':'');
  clearTimeout(window.__tt);window.__tt=setTimeout(function(){t.className='';},2400);
}
function cartCall(data){
  var fd=new FormData();fd.append('csrf',csrfToken());Object.keys(data).forEach(function(k){fd.append(k,data[k]);});
  return fetch('cart_api.php',{method:'POST',body:fd}).then(function(r){return r.json();});
}
(function(){
  var btn=document.getElementById('navToggle'),nav=document.getElementById('navMenu');
  if(btn&&nav)btn.addEventListener('click',function(){nav.classList.toggle('open');});

  // Global heart / save favourite click handler (works on index.php, foods.php, favorites.php)
  document.addEventListener('click', function(ev){
    var fb = ev.target.closest('.fav-btn');
    if(!fb) return;
    ev.preventDefault();
    ev.stopPropagation();
    fb.disabled = true;
    var fd = new FormData();
    fd.append('csrf', csrfToken());
    fd.append('id', fb.dataset.id);
    fetch('favorite_api.php', {method:'POST', body:fd})
      .then(function(r){return r.json();})
      .then(function(d){
        fb.disabled = false;
        if(!d.ok){
          toast(d.msg || 'Could not update favourite', true);
          return;
        }
        fb.classList.toggle('on', !!d.saved);
        var ic = fb.querySelector('i');
        if(ic) ic.className = (d.saved ? 'fa-solid' : 'fa-regular') + ' fa-heart';
        var card = fb.closest('.food');
        if(card) card.dataset.fav = d.saved ? '1' : '0';
        setFavBadge(d.count);
        toast(d.msg);
        // Remove card live on favorites.php when unsaved
        if(!d.saved && document.getElementById('favGrid') && card){
          card.remove();
          if(!document.querySelectorAll('#favGrid .food').length){
            var em = document.getElementById('favEmpty');
            if(em) em.style.display = 'block';
          }
        }
      })
      .catch(function(){ fb.disabled = false; toast('Network problem, try again', true); });
  });

  // Logout confirmation modal
  var lgModal   = document.getElementById('logoutModal');
  var lgCancel  = document.getElementById('logoutCancel');
  var lgConfirm = document.getElementById('logoutConfirm');

  function closeLogout(){
    if(!lgModal) return;
    lgModal.classList.remove('open');
    lgModal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('lg-lock');
  }
  document.addEventListener('click', function(ev){
    var lnk = ev.target.closest('a[data-logout], a[href$="logout.php"]');
    if(!lnk || lnk.id === 'logoutConfirm') return;
    ev.preventDefault();
    if(nav) nav.classList.remove('open');
    if(lgConfirm) lgConfirm.setAttribute('href', lnk.getAttribute('href'));
    if(lgModal){
      lgModal.classList.add('open');
      lgModal.setAttribute('aria-hidden', 'false');
      document.body.classList.add('lg-lock');
    }
  });
  if(lgCancel) lgCancel.addEventListener('click', closeLogout);
  if(lgModal) lgModal.addEventListener('click', function(ev){ if(ev.target === lgModal) closeLogout(); });
  document.addEventListener('keydown', function(ev){
    if(ev.key === 'Escape' && lgModal && lgModal.classList.contains('open')) closeLogout();
  });
})();
</script>
</body>
</html>
<?php
}