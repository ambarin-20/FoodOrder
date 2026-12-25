<?php
require 'site_lib.php';

$cats = $pdo->query("
    SELECT c.id, c.title, COUNT(f.id) AS total,
           (SELECT f2.image_name FROM foods f2
            WHERE f2.category_id = c.id AND f2.active = 'Yes'
              AND f2.image_name IS NOT NULL AND f2.image_name <> ''
            ORDER BY f2.id LIMIT 1) AS thumb
    FROM categories c
    LEFT JOIN foods f ON f.category_id = c.id AND f.active = 'Yes'
    WHERE c.active = 'Yes'
    GROUP BY c.id, c.title
    HAVING total > 0
    ORDER BY c.id
")->fetchAll();

$allFoods = $pdo->query("
    SELECT f.*, c.title AS cat
    FROM foods f
    LEFT JOIN categories c ON c.id = f.category_id
    WHERE f.active = 'Yes'
    ORDER BY f.id
")->fetchAll();

// হোম পেজে আগে শুধু যেগুলোর আসল ছবি আছে সেগুলো দেখাবে
$withPhoto = array_values(array_filter($allFoods, fn($f) => has_food_photo($f['image_name'] ?? '')));
$featured = array_slice($withPhoto ?: $allFoods, 0, 8);

site_head('Home', 'home');
?>
<section class="hero">
  <div class="wrap">
    <h1>Fresh Food, Delivered <span>Hot &amp; Fast</span></h1>
    <p>From juicy burgers and pizzas to Dhaka-style kacchi, crispy fried chicken and chilled drinks — order your favourites in seconds.</p>
    <form class="search" action="foods.php" method="get">
      <input type="text" name="q" placeholder="Search biryani, burger, pizza, drinks..." autocomplete="off">
      <button type="submit"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>
    <div class="row">
      <a href="foods.php" class="btn"><i class="fa-solid fa-burger"></i> Explore Full Menu</a>
      <a href="cart.php" class="btn line"><i class="fa-solid fa-cart-shopping"></i> View Cart</a>
    </div>
  </div>
</section>

<div class="features-strip">
  <div class="wrap features-grid">
    <div class="feat"><div class="fi"><i class="fa-solid fa-motorcycle"></i></div><div><b>Fast Delivery</b><small>Hot food at your door in ~30–40 min</small></div></div>
    <div class="feat"><div class="fi"><i class="fa-solid fa-fire-burner"></i></div><div><b>Freshly Prepared</b><small>Cooked to order with quality ingredients</small></div></div>
    <div class="feat"><div class="fi"><i class="fa-solid fa-wallet"></i></div><div><b>Easy Payment</b><small>Cash on delivery &amp; quick checkout</small></div></div>
    <div class="feat"><div class="fi"><i class="fa-solid fa-headset"></i></div><div><b>Live Support</b><small>Friendly help via Contact page</small></div></div>
  </div>
</div>

<section class="sec alt">
  <div class="wrap">
    <div class="sec-title">
      <h2>Browse by Category</h2>
      <p>Pick a craving and jump straight to that menu section</p>
    </div>
    <div class="cats">
      <?php foreach ($cats as $c): ?>
        <a class="cat-card" href="foods.php#cat-<?= (int)$c['id'] ?>">
          <div class="ic" style="background:#fff3e8">
            <?php if (has_food_photo($c['thumb'] ?? '')): ?>
              <img src="img/food/<?= e($c['thumb']) ?>" alt="<?= e($c['title']) ?>" loading="lazy">
            <?php else: ?>
              <?= cat_emoji($c['title']) ?>
            <?php endif; ?>
          </div>
          <b><?= e($c['title']) ?></b>
          <small><?= (int)$c['total'] ?> items</small>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="sec">
  <div class="wrap">
    <div class="sec-title">
      <h2>Popular Picks</h2>
      <p>Customer favourites ready to add straight to your cart</p>
    </div>
    <div class="grid">
      <?php foreach ($featured as $i => $f) echo food_card($f, $i); ?>
    </div>
    <div style="text-align:center;margin-top:34px">
      <a href="foods.php" class="btn">View All Menu Items <i class="fa-solid fa-arrow-right"></i></a>
    </div>
  </div>
</section>

<section class="sec alt">
  <div class="wrap">
    <div class="sec-title">
      <h2>How It Works</h2>
      <p>Ordering your next meal takes less than a minute</p>
    </div>
    <div class="steps">
      <div class="step"><div class="no"><i class="fa-solid fa-magnifying-glass"></i></div><h3>1. Choose Your Food</h3><p>Browse categories or search instantly from our fresh menu.</p></div>
      <div class="step"><div class="no"><i class="fa-solid fa-cart-plus"></i></div><h3>2. Add to Cart</h3><p>Pick your quantity and adjust items anytime before checkout.</p></div>
      <div class="step"><div class="no"><i class="fa-solid fa-box-open"></i></div><h3>3. Enjoy at Home</h3><p>Confirm delivery details and enjoy fresh food at your table.</p></div>
    </div>
  </div>
</section>

<section class="cta">
  <div class="wrap">
    <h2>Hungry right now? Let us cook tonight.</h2>
    <a href="foods.php" class="btn"><i class="fa-solid fa-bolt"></i> Order Now</a>
  </div>
</section>

<script>
document.addEventListener('click', function (ev) {
  var card = ev.target.closest('.food');
  if (!card) return;
  var qv = card.querySelector('.qv');
  var n = parseInt(qv.textContent, 10) || 1;
  if (ev.target.closest('.plus')) { qv.textContent = Math.min(10, n + 1); return; }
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