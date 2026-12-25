<?php
require 'site_lib.php';

$cats = $pdo->query("SELECT c.id, c.title, c.image_name, COUNT(f.id) AS n
                     FROM categories c LEFT JOIN foods f ON f.category_id = c.id AND f.active = 'Yes'
                     WHERE c.active = 'Yes' GROUP BY c.id ORDER BY c.id")->fetchAll();

$popular = $pdo->query("SELECT f.id, f.title, f.description, f.price, f.image_name, f.category_id, c.title AS cat,
                               COALESCE(SUM(oi.quantity), 0) AS sold
                        FROM foods f
                        LEFT JOIN categories c ON c.id = f.category_id
                        LEFT JOIN order_items oi ON oi.food_id = f.id
                        WHERE f.active = 'Yes'
                        GROUP BY f.id ORDER BY sold DESC, RAND() LIMIT 8")->fetchAll();

site_head('Order fresh food online', 'home'); ?>

<section class="hero">
  <div class="wrap">
    <h1>Hungry? Get <span>fresh &amp; tasty</span> food at your door</h1>
    <p>Burgers, pizza, biryani, kebabs, noodles, desserts and more. Order in a minute and pay in cash when it arrives.</p>
    <form class="search" action="foods.php" method="GET">
      <input type="text" name="q" placeholder="Search for burger, biryani, pizza..." autocomplete="off">
      <button type="submit"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>
    <div class="row">
      <a class="btn" href="foods.php"><i class="fa-solid fa-utensils"></i> Order now</a>
      <a class="btn line" href="#categories">Browse categories</a>
    </div>
  </div>
</section>

<section class="sec" id="categories">
  <div class="wrap">
    <div class="sec-title"><h2>Explore our categories</h2><p>Pick what you feel like eating today</p></div>
    <div class="cats">
      <?php foreach ($cats as $c):
        $img = basename((string)$c['image_name']);
        $has = ($img !== '' && is_file(__DIR__ . '/img/category/' . $img)); ?>
        <a class="cat-card" href="foods.php#cat-<?= (int)$c['id'] ?>">
          <div class="ic" style="background:<?= cat_gradient((int)$c['id']) ?>">
            <?php if ($has): ?><img src="img/category/<?= e(rawurlencode($img)) ?>" alt="<?= e($c['title']) ?>" loading="lazy">
            <?php else: ?><?= cat_emoji($c['title']) ?><?php endif; ?>
          </div>
          <b><?= e($c['title']) ?></b>
          <small><?= (int)$c['n'] ?> items</small>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="sec alt">
  <div class="wrap">
    <div class="sec-title"><h2>Popular right now</h2><p>Customer favourites, add them to your cart in one tap</p></div>
    <div class="grid" id="popular">
      <?php foreach ($popular as $i => $f) echo food_card($f, $i); ?>
    </div>
    <div style="text-align:center;margin-top:30px"><a class="btn ghost" href="foods.php">See the full menu &rarr;</a></div>
  </div>
</section>

<section class="sec">
  <div class="wrap">
    <div class="sec-title"><h2>How it works</h2><p>Three easy steps from hungry to happy</p></div>
    <div class="steps">
      <div class="step"><div class="no"><i class="fa-solid fa-list-check"></i></div><h3>1. Choose your food</h3><p>Browse the menu by category and add anything you like to your cart.</p></div>
      <div class="step"><div class="no"><i class="fa-solid fa-user-check"></i></div><h3>2. Sign in &amp; confirm</h3><p>Log in or sign up once, enter your address and place the order.</p></div>
      <div class="step"><div class="no"><i class="fa-solid fa-motorcycle"></i></div><h3>3. Enjoy at home</h3><p>We deliver it hot and fresh. Pay in cash when it arrives.</p></div>
    </div>
  </div>
</section>

<section class="cta">
  <div class="wrap"><h2>Ready to order your favourite meal?</h2><a class="btn" href="foods.php">Start ordering</a></div>
</section>

<script>
document.getElementById('popular').addEventListener('click', function (ev) {
  var card = ev.target.closest('.food');
  if (!card) return;
  var qv = card.querySelector('.qv');
  var n = parseInt(qv.textContent, 10);
  if (ev.target.closest('.plus')) { qv.textContent = Math.min(10, n + 1); return; }
  if (ev.target.closest('.minus')) { qv.textContent = Math.max(1, n - 1); return; }
  var btn = ev.target.closest('.add');
  if (!btn) return;
  btn.disabled = true;
  cartCall({ action: 'add', id: card.dataset.id, qty: n }).then(function (d) {
    btn.disabled = false;
    if (!d.ok) { toast(d.msg || 'Could not add', true); return; }
    setBadge(d.count);
    qv.textContent = 1;
    toast(card.querySelector('h3').textContent + ' added to cart');
    btn.classList.add('done');
    setTimeout(function () { btn.classList.remove('done'); }, 900);
  }).catch(function () { btn.disabled = false; toast('Network problem, try again', true); });
});
</script>
<?php site_foot();