<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/db_connect.php';

function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function tk($n) {
    return '&#2547; ' . number_format((float)$n, 2);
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
    $text = strtolower(($f['title'] ?? '') . ' ' . ($f['description'] ?? '') . ' ' . ($f['cat'] ?? ''));
    $id = (int)$f['id'];
    $price = (float)$f['price'];
    ob_start(); ?>
    <article class="food" data-id="<?= $id ?>" data-price="<?= $price ?>" data-i="<?= (int)$i ?>" data-text="<?= e($text) ?>">
      <div class="pic"><?= food_img($f) ?></div>
      <div class="body">
        <?php if (!empty($f['cat'])): ?><span class="tag"><?= e($f['cat']) ?></span><?php endif; ?>
        <h3><?= e($f['title']) ?></h3>
        <div class="desc"><?= e($f['description'] ?? '') ?></div>
        <div class="row">
          <div class="price"><?= tk($price) ?></div>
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
    if (!$cart) return ['items' => [], 'count' => 0, 'total' => 0.0];
    $ids = array_values(array_filter(array_map('intval', array_keys($cart)), fn($v) => $v > 0));
    if (!$ids) return ['items' => [], 'count' => 0, 'total' => 0.0];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT f.id, f.title, f.price, f.image_name, f.category_id, c.title AS cat
                         FROM foods f LEFT JOIN categories c ON c.id = f.category_id
                         WHERE f.id IN ($in) AND f.active = 'Yes'");
    $st->execute($ids);
    $items = []; $count = 0; $total = 0.0;
    foreach ($st->fetchAll() as $row) {
        $qty = max(1, (int)($cart[(int)$row['id']] ?? 1));
        $line = (float)$row['price'] * $qty;
        $row['qty'] = $qty; $row['line'] = $line;
        $items[] = $row; $count += $qty; $total += $line;
    }
    return ['items' => $items, 'count' => $count, 'total' => $total];
}
function site_head($title = 'Food Order', $active = '') {
    $cnt = cart_count();
    $logged = isset($_SESSION['user_id']);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> &middot; FoodOrder</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="css/site.css">
  <style>
    .food .pic{aspect-ratio:4/3;overflow:hidden;background:#f3ece6}
    .food .pic img{width:100%;height:100%;object-fit:cover;transition:.4s}
    .food:hover .pic img{transform:scale(1.06)}
    .food .body{padding:14px 16px 16px;display:flex;flex-direction:column;flex:1;gap:6px}
    .food .tag{align-self:flex-start;font-size:11px;font-weight:600;color:var(--o2);background:#fff0e5;padding:3px 9px;border-radius:999px}
    .food .body h3{font-size:16px;color:var(--txt)}
    .food .desc{font-size:13px;color:var(--mut);line-height:1.45;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:38px}
    .food .row{margin-top:auto;padding-top:8px;display:flex;flex-direction:column;gap:10px}
    .food .price{margin:0;font-size:18px;font-weight:700;color:var(--o2)}
    .act-mini{display:flex;gap:8px;align-items:center}
    .act-mini .add{flex:1}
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
    .c-form input,.c-form textarea{width:100%;padding:12px 14px;border:1.5px solid #e4dbd3;border-radius:12px;font-size:14px;font-family:inherit;outline:none}
    .c-form input:focus,.c-form textarea:focus{border-color:var(--o)}
    .c-form textarea{min-height:130px;resize:vertical}
    .c-two{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .alert{padding:12px 16px;border-radius:12px;margin-bottom:14px;font-size:14px;font-weight:500}
    .alert.ok{background:#e7f7ec;color:#146c36;border:1px solid #bce5c8}
    .alert.err{background:#fdeceb;color:#a6261d;border:1px solid #f5c2be}
    .cart-link-pill{display:inline-flex;align-items:center;gap:6px;background:var(--o);color:#fff!important;padding:7px 14px;border-radius:999px;font-weight:600;font-size:13px}
    @media(max-width:820px){.contact-grid,.c-two{grid-template-columns:1fr}}

    /* Responsive food cards fix (index.php + foods.php) */
    .food{min-width:0}
    .food .add{
      display:inline-flex;align-items:center;justify-content:center;gap:6px;
      white-space:nowrap;height:auto;min-height:37px;padding:8px 12px
    }
    .food .qty{flex-shrink:0}
    @media(max-width:480px){
      .grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
      .food .body{padding:10px 10px 12px;gap:5px}
      .food .tag{font-size:10px;padding:2px 8px}
      .food .body h3{font-size:14px;line-height:1.3;margin:0}
      .food .desc{display:none}
      .food .row{padding-top:4px;gap:8px}
      .food .price{font-size:15px}
      .act-mini{flex-direction:column;align-items:stretch;gap:7px}
      .act-mini .qty{width:100%;justify-content:space-between}
      .act-mini .qty button{flex:1;height:32px;min-width:0}
      .act-mini .add{flex:none;width:100%;min-height:36px;font-size:13px}
      .food .pic .fo-card-disc,.food .pic .fo-card-rate{top:7px;font-size:10px;padding:4px 7px}
      .food .pic .fo-card-disc{left:7px}
      .food .pic .fo-card-rate{right:7px}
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
      <a href="contact.php" class="lnk <?= $active === 'contact' ? 'on' : '' ?>">Contact</a>
      <?php if ($logged): ?>
        <a href="my_orders.php" class="lnk <?= $active === 'orders' ? 'on' : '' ?>">My Orders</a>
        <a href="logout.php" class="lnk">Logout</a>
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
<script>
function money(n){return '\u09F3 ' + Number(n || 0).toFixed(2);}
function setBadge(n){var b=document.getElementById('cartBadge');if(b)b.textContent=n;}
function toast(msg,err){
  var t=document.getElementById('toast');if(!t)return;
  t.textContent=msg;t.className='show'+(err?' bad':'');
  clearTimeout(window.__tt);window.__tt=setTimeout(function(){t.className='';},2200);
}
function cartCall(data){
  var fd=new FormData();Object.keys(data).forEach(function(k){fd.append(k,data[k]);});
  return fetch('cart_api.php',{method:'POST',body:fd}).then(function(r){return r.json();});
}
(function(){
  var btn=document.getElementById('navToggle'),nav=document.getElementById('navMenu');
  if(btn&&nav)btn.addEventListener('click',function(){nav.classList.toggle('open');});
})();
</script>
</body>
</html>
<?php
}