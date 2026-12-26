<?php
require 'site_lib.php';

$d = cart_details($pdo);
$logged = isset($_SESSION['user_id']);

site_head('Your cart', 'cart'); ?>

<section class="page-hero">
  <div class="wrap"><h1>Your Cart</h1><p>Discounted prices are applied automatically.</p></div>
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
        <div class="ci" data-id="<?= (int)$it['id'] ?>">
          <div class="pic"><?= food_img(['title' => $it['title'], 'image_name' => $it['image_name'], 'category_id' => $it['category_id'], 'cat' => $it['cat']]) ?></div>
          <div class="t">
            <h3><?= e($it['title']) ?></h3>
            <?php if ($it['discount_percent'] > 0): ?>
              <small>
                <strong style="color:var(--o2)"><?= tk($it['price']) ?></strong>
                <del style="color:#999;margin-left:4px"><?= tk($it['orig_price']) ?></del>
                <span style="background:#fff1e8;color:var(--o2);padding:1px 6px;border-radius:999px;font-size:10px;font-weight:700;margin-left:4px"><?= (int)$it['discount_percent'] ?>% OFF</span>
              </small>
            <?php else: ?>
              <small><?= tk($it['price']) ?> each</small>
            <?php endif; ?>
            <br>
            <button class="rm" type="button"><i class="fa-solid fa-trash-can"></i> Remove</button>
          </div>
          <div class="qty">
            <button type="button" class="minus" aria-label="Less">&minus;</button>
            <span class="qv"><?= (int)$it['qty'] ?></span>
            <button type="button" class="plus" aria-label="More">+</button>
          </div>
          <div class="line-total">
            <span class="lt-final"><?= tk($it['line']) ?></span>
            <?php if ($it['discount_percent'] > 0): ?>
              <div class="lt-orig" style="font-size:11px;color:#999;text-decoration:line-through;font-weight:500"><?= tk($it['line_orig']) ?></div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <aside class="box sum">
      <h3>Order summary</h3>
      <div class="r"><span>Items</span><span id="sCount"><?= (int)$d['count'] ?></span></div>
      <div class="r"><span>Subtotal</span><span id="sOrig"><?= tk($d['subtotal_orig']) ?></span></div>
      <div class="r" id="sSaveRow" style="<?= $d['savings'] > 0 ? '' : 'display:none;' ?>color:#15803d;font-weight:600">
        <span>Discount Savings</span><span id="sSave">&minus; <?= tk($d['savings']) ?></span>
      </div>
      <div class="r"><span>Payment</span><span>Cash on delivery</span></div>
      <div class="r tot"><span>Total</span><span id="sTotal"><?= tk($d['total']) ?></span></div>
      <a class="btn" href="checkout.php">Proceed to Checkout</a>
      <?php if (!$logged): ?>
        <p class="note"><i class="fa-solid fa-circle-info"></i> You can keep shopping without an account. At checkout you will be asked to log in before placing the order.</p>
      <?php endif; ?>
      <a class="btn ghost" href="foods.php" style="width:100%;margin-top:10px">Add more food</a>
    </aside>
  </div>
</div>

<script>
(function () {
  var box = document.getElementById('items');

  function syncSummary(d, row) {
    setBadge(d.count);
    document.getElementById('sCount').textContent = d.count;
    document.getElementById('sOrig').textContent  = money(d.subtotal_orig);
    document.getElementById('sTotal').textContent = money(d.total);

    var sr = document.getElementById('sSaveRow');
    var ss = document.getElementById('sSave');
    if (d.savings > 0) {
      sr.style.display = '';
      ss.textContent = '\u2212 ' + money(d.savings);
    } else {
      sr.style.display = 'none';
    }

    if (row) {
      if (d.qty <= 0) {
        row.remove();
      } else {
        row.querySelector('.qv').textContent = d.qty;
        row.querySelector('.lt-final').textContent = money(d.line);
        var lo = row.querySelector('.lt-orig');
        if (lo) lo.textContent = money(d.line_orig);
      }
    }

    var hasItems = d.count > 0;
    document.getElementById('emptyCart').style.display = hasItems ? 'none' : '';
    document.getElementById('cartGrid').style.display  = hasItems ? '' : 'none';
  }

  box.addEventListener('click', function (ev) {
    var row = ev.target.closest('.ci');
    if (!row) return;
    var id = row.dataset.id;
    var qv = row.querySelector('.qv');
    var cur = parseInt(qv.textContent, 10) || 1;

    if (ev.target.closest('.rm')) {
      cartCall({ action: 'remove', id: id }).then(function (d) {
        if (!d.ok) { toast(d.msg || 'Error', true); return; }
        syncSummary(d, row);
        toast('Item removed');
      });
      return;
    }

    var next = null;
    if (ev.target.closest('.plus'))  next = Math.min(20, cur + 1);
    if (ev.target.closest('.minus')) next = cur - 1;
    if (next === null) return;

    cartCall({ action: 'set', id: id, qty: next }).then(function (d) {
      if (!d.ok) { toast(d.msg || 'Error', true); return; }
      syncSummary(d, row);
    });
  });
})();
</script>
<?php site_foot();