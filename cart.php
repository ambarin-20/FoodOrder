<?php
require 'site_lib.php';

$d = cart_details($pdo);
$logged = isset($_SESSION['user_id']);

site_head('Your cart', 'cart'); ?>

<section class="page-hero">
  <div class="wrap"><h1>Your Cart</h1><p>Check your items, then go to checkout.</p></div>
</section>

<div class="wrap">
  <div id="emptyCart" class="empty-cart" style="<?= $d['items'] ? 'display:none' : '' ?>">
    <div class="big">&#128722;</div>
    <h2>Your cart is empty</h2>
    <p style="color:#7d746d">Add some tasty food from our menu.</p>
    <a class="btn" href="foods.php">Browse the menu</a>
  </div>

  <div class="cart-grid" id="cartGrid" style="<?= $d['items'] ? '' : 'display:none' ?>">
    <div class="box" id="items">
      <?php foreach ($d['items'] as $it): ?>
        <div class="ci" data-id="<?= (int)$it['id'] ?>" data-price="<?= (float)$it['price'] ?>">
          <div class="pic"><?= food_img(['title' => $it['title'], 'image_name' => $it['image_name'], 'category_id' => $it['category_id'], 'cat' => $it['cat']]) ?></div>
          <div class="t">
            <h3><?= e($it['title']) ?></h3>
            <small><?= tk($it['price']) ?> each</small><br>
            <button class="rm" type="button"><i class="fa-solid fa-trash-can"></i> Remove</button>
          </div>
          <div class="qty"><button type="button" class="minus" aria-label="Less">&minus;</button><span class="qv"><?= (int)$it['qty'] ?></span><button type="button" class="plus" aria-label="More">+</button></div>
          <div class="line-total"><?= tk($it['line']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>

    <aside class="box sum">
      <h3>Order summary</h3>
      <div class="r"><span>Items</span><span id="sCount"><?= (int)$d['count'] ?></span></div>
      <div class="r"><span>Payment</span><span>Cash on delivery</span></div>
      <div class="r tot"><span>Total</span><span id="sTotal"><?= tk($d['total']) ?></span></div>
      <a class="btn" href="checkout.php">Proceed to Checkout</a>
      <?php if (!$logged): ?>
        <p class="note"><i class="fa-solid fa-circle-info"></i> You can keep shopping without an account. At checkout you will be asked to log in or sign up before placing the order.</p>
      <?php endif; ?>
      <a class="btn ghost" href="foods.php" style="width:100%;margin-top:10px">Add more food</a>
    </aside>
  </div>
</div>

<script>
(function () {
  var box = document.getElementById('items');

  function refresh(d, row) {
    setBadge(d.count);
    document.getElementById('sCount').textContent = d.count;
    document.getElementById('sTotal').textContent = money(d.total);
    if (d.count === 0) {
      document.getElementById('cartGrid').style.display = 'none';
      document.getElementById('emptyCart').style.display = 'block';
    }
  }

  box.addEventListener('click', function (ev) {
    var row = ev.target.closest('.ci');
    if (!row) return;
    var id = row.dataset.id;
    var qv = row.querySelector('.qv');
    var n = parseInt(qv.textContent, 10);
    var call = null;

    if (ev.target.closest('.plus')) call = { action: 'set', id: id, qty: Math.min(20, n + 1) };
    else if (ev.target.closest('.minus')) call = { action: 'set', id: id, qty: n - 1 };
    else if (ev.target.closest('.rm')) call = { action: 'remove', id: id };
    if (!call) return;

    cartCall(call).then(function (d) {
      if (!d.ok) { toast(d.msg || 'Could not update', true); return; }
      if (d.qty <= 0) { row.remove(); }
      else {
        qv.textContent = d.qty;
        row.querySelector('.line-total').textContent = money(d.line);
      }
      refresh(d, row);
    }).catch(function () { toast('Network problem, try again', true); });
  });
})();
</script>
<?php site_foot();