<?php
require 'site_lib.php';

$logged = isset($_SESSION['user_id']);
$foods  = [];
$ready  = site_has_table($pdo, 'favorites');

if ($logged && $ready) {
    $hasDisc   = site_has_col($pdo, 'foods', 'discount_percent');
    $hasRating = site_has_col($pdo, 'foods', 'rating');
    $extra = ($hasDisc ? ', f.discount_percent' : ', 0 AS discount_percent')
           . ($hasRating ? ', f.rating' : ', 0 AS rating');

    $st = $pdo->prepare("
        SELECT f.id, f.title, f.description, f.price, f.image_name, f.category_id, c.title AS cat $extra
        FROM favorites fav
        INNER JOIN foods f ON f.id = fav.food_id AND f.active = 'Yes'
        LEFT JOIN categories c ON c.id = f.category_id
        WHERE fav.user_id = ?
        ORDER BY fav.created_at DESC
    ");
    $st->execute([(int)$_SESSION['user_id']]);
    $foods = $st->fetchAll();
}

site_head('Saved Favourites', 'favorites'); ?>

<section class="page-hero">
  <div class="wrap">
    <h1><i class="fa-solid fa-heart" style="color:#ff9e75"></i> Saved Favourites</h1>
    <p>Your favourite dishes, ready to reorder in one tap.</p>
  </div>
</section>

<div class="wrap" style="padding:36px 0 70px">
  <?php if (!$logged): ?>
    <div class="box" style="text-align:center;padding:54px 20px;max-width:520px;margin:0 auto">
      <div style="font-size:46px;color:#e11d48;margin-bottom:10px"><i class="fa-regular fa-heart"></i></div>
      <h2>Login to view saved favourites</h2>
      <p style="color:var(--mut);font-size:14px;margin:8px 0 22px">Save your favourite foods from the menu and come back to them anytime.</p>
      <a class="btn" href="login.php"><i class="fa-solid fa-right-to-bracket"></i> Login Now</a>
    </div>
  <?php elseif (!$ready): ?>
    <div class="alert err">Please run <strong>upgrade_v2.sql</strong> in phpMyAdmin to enable Saved Favourites.</div>
  <?php elseif (!$foods): ?>
    <div class="box" id="favEmpty" style="text-align:center;padding:54px 20px;max-width:520px;margin:0 auto">
      <div style="font-size:46px;color:#d6cbc2;margin-bottom:10px"><i class="fa-regular fa-heart"></i></div>
      <h2>No favourites saved yet</h2>
      <p style="color:var(--mut);font-size:14px;margin:8px 0 22px">Tap the heart icon on any dish in our menu to save it here.</p>
      <a class="btn" href="foods.php"><i class="fa-solid fa-utensils"></i> Browse Menu</a>
    </div>
  <?php else: ?>
    <div class="grid" id="favGrid">
      <?php foreach ($foods as $i => $f) echo food_card($f, $i); ?>
    </div>
    <div class="box" id="favEmpty" style="display:none;text-align:center;padding:54px 20px;max-width:520px;margin:20px auto 0">
      <div style="font-size:46px;color:#d6cbc2;margin-bottom:10px"><i class="fa-regular fa-heart"></i></div>
      <h2>No favourites left</h2>
      <p style="color:var(--mut);font-size:14px;margin:8px 0 22px">Tap the heart icon on any food in the menu to add it back.</p>
      <a class="btn" href="foods.php"><i class="fa-solid fa-utensils"></i> Browse Menu</a>
    </div>
  <?php endif; ?>
</div>

<script>
document.addEventListener('click', function (ev) {
  var card = ev.target.closest('.food');
  if (!card) return;
  var qv = card.querySelector('.qv');
  var n = parseInt(qv.textContent, 10) || 1;
  if (ev.target.closest('.plus'))  { qv.textContent = Math.min(10, n + 1); return; }
  if (ev.target.closest('.minus')) { qv.textContent = Math.max(1, n - 1); return; }
  var btn = ev.target.closest('.add');
  if (!btn) return;
  btn.disabled = true;
  cartCall({ action: 'add', id: card.dataset.id, qty: n }).then(function (d) {
    btn.disabled = false;
    if (!d.ok) { toast(d.msg || 'Could not add', true); return; }
    setBadge(d.count); qv.textContent = 1;
    toast(card.querySelector('h3').textContent + ' added to cart');
    btn.classList.add('done'); setTimeout(function () { btn.classList.remove('done'); }, 900);
  }).catch(function () { btn.disabled = false; toast('Network problem, try again', true); });
});
</script>
<?php site_foot();