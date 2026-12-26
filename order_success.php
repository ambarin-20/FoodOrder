<?php
require 'site_lib.php';
require 'track_lib.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$uid   = (int)$_SESSION['user_id'];
$id    = (int)($_GET['id'] ?? 0);
$isNew = (($_GET['new'] ?? '') === '1');

$st = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
$st->execute([$id, $uid]);
$order = $st->fetch();

if (!$order) {
    site_head('Order not found', 'orders'); ?>
    <div class="wrap" style="padding:60px 0">
      <div class="box" style="text-align:center;max-width:480px;margin:0 auto;padding:40px">
        <h2>Order not found.</h2>
        <a class="btn" href="my_orders.php" style="margin-top:14px">My Orders</a>
      </div>
    </div>
    <?php site_foot(); exit;
}

// Fetch order items
$itSt = $pdo->prepare("
    SELECT oi.*, f.title AS food_title, f.image_name
    FROM order_items oi
    LEFT JOIN foods f ON f.id = oi.food_id
    WHERE oi.order_id = ?
");
$itSt->execute([$id]);
$items = $itSt->fetchAll();

// Fetch any reviews already submitted by this user for this order
$myReviews = [];
if (site_has_table($pdo, 'food_reviews')) {
    $rvSt = $pdo->prepare("SELECT food_id, rating, comment FROM food_reviews WHERE order_id = ? AND user_id = ?");
    $rvSt->execute([$id, $uid]);
    foreach ($rvSt->fetchAll() as $rv) {
        $myReviews[(int)$rv['food_id']] = $rv;
    }
}

$status    = $order['status'] ?? 'Confirmed';
$steps     = fo_track_steps();
$curIdx    = fo_status_index($status);
$etaInfo   = fo_eta_display($order);
$cancelled = ($status === 'Cancelled');
$delivered = ($status === 'Delivered');

site_head('Order #' . $id, 'orders'); ?>

<style>
  .trk-wrap { max-width:860px; margin:0 auto; padding:34px 0 70px; display:flex; flex-direction:column; gap:22px; }
  .conf-banner {
    background:linear-gradient(135deg,#15803d,#16a34a); color:#fff;
    border-radius:18px; padding:24px 26px; display:flex; align-items:center; gap:18px;
    box-shadow:0 12px 28px rgba(22,163,74,.24);
  }
  .conf-banner.cancel { background:linear-gradient(135deg,#b91c1c,#dc2626); box-shadow:0 12px 28px rgba(220,38,38,.22); }
  .conf-banner .big-ic { width:56px; height:56px; border-radius:50%; background:rgba(255,255,255,.2); display:flex; align-items:center; justify-content:center; font-size:28px; flex-shrink:0; }
  .conf-banner h1 { font-size:22px; margin:0 0 4px; }
  .conf-banner p { margin:0; font-size:13.5px; opacity:.94; }

  .eta-box {
    background:#fff5ee; border:1.5px solid #ffd5b8; border-radius:16px;
    padding:16px 20px; display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap;
  }
  .eta-left { display:flex; align-items:center; gap:12px; }
  .eta-left .ic { width:44px; height:44px; border-radius:12px; background:var(--o2); color:#fff; display:flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0; }
  .eta-left b { display:block; font-size:16px; color:#7c2d12; }
  .eta-left small { color:#9a3412; font-size:12.5px; }

  /* 5-step tracker */
  .timeline { display:grid; grid-template-columns:repeat(5,1fr); gap:8px; margin-top:18px; position:relative; }
  .t-step { text-align:center; position:relative; padding:0 4px; }
  .t-step::before {
    content:""; position:absolute; top:20px; left:-50%; right:50%; height:4px;
    background:#e9e1d9; z-index:0;
  }
  .t-step:first-child::before { display:none; }
  .t-step.done::before, .t-step.curr::before { background:var(--o2); }
  .t-dot {
    width:42px; height:42px; border-radius:50%; margin:0 auto 8px;
    background:#f3ece6; color:#9c9087; border:3px solid #fff;
    display:flex; align-items:center; justify-content:center; font-size:16px;
    position:relative; z-index:1; box-shadow:0 2px 8px rgba(0,0,0,.08);
  }
  .t-step.done .t-dot { background:#16a34a; color:#fff; }
  .t-step.curr .t-dot { background:var(--o2); color:#fff; box-shadow:0 0 0 5px rgba(255,61,0,.18); }
  .t-step b { display:block; font-size:12.5px; color:#6b625b; }
  .t-step.done b, .t-step.curr b { color:var(--txt); }
  .t-step small { display:block; font-size:11px; color:var(--mut); line-height:1.35; margin-top:2px; }

  .ord-table { width:100%; border-collapse:collapse; margin-top:8px; }
  .ord-table th, .ord-table td { padding:10px 8px; border-bottom:1px solid var(--line); font-size:14px; text-align:left; }
  .ord-table th:last-child, .ord-table td:last-child { text-align:right; }

  /* Review cards */
  .rv-card { border:1px solid var(--line); border-radius:14px; padding:14px 16px; margin-top:12px; background:#fffdfb; }
  .rv-head { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:8px; }
  .rv-stars { display:inline-flex; gap:6px; }
  .rv-star { border:0; background:none; padding:2px; font-size:22px; color:#ddd4cb; cursor:pointer; transition:.12s; }
  .rv-star.lit { color:#f59e0b; }
  .rv-ta { width:100%; min-height:66px; border:1.5px solid #e4dbd3; border-radius:10px; padding:9px 12px; font:inherit; font-size:13.5px; resize:vertical; outline:none; }
  .rv-ta:focus { border-color:var(--o); }
  .rv-msg { font-size:12.5px; font-weight:600; margin-left:8px; }

  @media (max-width:680px) {
    .timeline { grid-template-columns:1fr; gap:12px; }
    .t-step { display:grid; grid-template-columns:46px 1fr; text-align:left; align-items:center; gap:10px; padding:0; }
    .t-step::before { top:-18px; bottom:auto; left:20px; right:auto; width:4px; height:22px; }
    .t-dot { margin:0; }
    .conf-banner { flex-direction:column; text-align:center; }
  }
</style>

<div class="wrap">
  <div class="trk-wrap">

    <!-- 1. Order Confirmed Banner -->
    <div class="conf-banner <?= $cancelled ? 'cancel' : '' ?>">
      <div class="big-ic">
        <i class="fa-solid <?= $cancelled ? 'fa-circle-xmark' : ($delivered ? 'fa-house-circle-check' : 'fa-circle-check') ?>"></i>
      </div>
      <div>
        <h1>
          <?php if ($cancelled): ?>
            Order #<?= (int)$id ?> Cancelled
          <?php elseif ($delivered): ?>
            Order #<?= (int)$id ?> Delivered!
          <?php else: ?>
            Order Confirmed! (#<?= (int)$id ?>)
          <?php endif; ?>
        </h1>
        <p>
          <?php if ($cancelled): ?>
            This order was cancelled. Please contact us if you need help.
          <?php elseif ($delivered): ?>
            Thank you for ordering with FoodOrder. Please share your review below!
          <?php else: ?>
            We received your order<?= !empty($order['delivery_area']) ? ' for <strong>' . e($order['delivery_area']) . '</strong>' : '' ?>. We will update each stage live below.
          <?php endif; ?>
        </p>
      </div>
    </div>

    <!-- 2. Location-wise Estimated Delivery Time -->
    <div class="eta-box">
      <div class="eta-left">
        <div class="ic"><i class="fa-solid fa-motorcycle"></i></div>
        <div>
          <b><?= e($etaInfo['headline']) ?></b>
          <small><?= e($etaInfo['sub']) ?></small>
        </div>
      </div>
      <div><?= fo_status_badge($status) ?></div>
    </div>

    <!-- 3. Live Order Status Timeline -->
    <?php if (!$cancelled): ?>
    <div class="box">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <h2 style="font-size:18px">Live Order Status</h2>
        <?php if (!$delivered): ?>
          <small style="color:var(--mut)"><i class="fa-solid fa-rotate"></i> Auto-refreshes every 20s</small>
        <?php endif; ?>
      </div>
      <div class="timeline">
        <?php $sIdx = 0; foreach ($steps as $key => $info):
          $cls = $sIdx < $curIdx ? 'done' : ($sIdx === $curIdx ? 'curr' : '');
        ?>
          <div class="t-step <?= $cls ?>">
            <div class="t-dot"><i class="fa-solid <?= $info['icon'] ?>"></i></div>
            <div>
              <b><?= e($info['label']) ?></b>
              <small><?= e($info['desc']) ?></small>
            </div>
          </div>
        <?php $sIdx++; endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- 4. Order Receipt -->
    <div class="box">
      <h2 style="font-size:18px;margin-bottom:8px">Order Details</h2>
      <p style="font-size:13px;color:var(--mut);margin:0 0 12px">
        Placed: <?= e(date('d M Y, g:i A', strtotime($order['created_at'] ?? 'now'))) ?>
        <?php if (!empty($order['address'])): ?>
          &middot; Address: <strong><?= e($order['address']) ?></strong><?= !empty($order['delivery_area']) ? ', ' . e($order['delivery_area']) : '' ?>
        <?php endif; ?>
      </p>

      <table class="ord-table">
        <tr><th>Item</th><th>Qty</th><th>Price</th></tr>
        <?php foreach ($items as $it):
          $qty = (int)($it['quantity'] ?? $it['qty'] ?? 1);
          $prc = (float)($it['price'] ?? $it['unit_price'] ?? 0);
          $ln  = (float)($it['line_total'] ?? $it['subtotal'] ?? ($prc * $qty));
          $nm  = $it['food_title'] ?? $it['title'] ?? ('Item #' . ($it['food_id'] ?? ''));
        ?>
          <tr>
            <td><?= e($nm) ?></td>
            <td><?= $qty ?></td>
            <td><?= tk($ln) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!empty($order['discount_amount']) && (float)$order['discount_amount'] > 0): ?>
          <tr>
            <td colspan="2" style="color:#15803d;font-weight:600">Discount Savings</td>
            <td style="color:#15803d;font-weight:600">&minus; <?= tk($order['discount_amount']) ?></td>
          </tr>
        <?php endif; ?>
        <tr>
          <th colspan="2" style="font-size:16px">Total (<?= e($order['payment_method'] ?? 'COD') ?>)</th>
          <th style="font-size:16px;color:var(--o2)"><?= tk($order['total_price']) ?></th>
        </tr>
      </table>

      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px">
        <a class="btn" href="foods.php"><i class="fa-solid fa-utensils"></i> Order More Food</a>
        <a class="btn ghost" href="my_orders.php"><i class="fa-solid fa-list"></i> My Orders</a>
      </div>
    </div>

    <!-- 5. Rate & Review Items (available immediately after successful order) -->
    <?php if (!$cancelled && $items): ?>
    <div class="box" id="reviewSection">
      <h2 style="font-size:18px;margin-bottom:4px"><i class="fa-solid fa-star" style="color:#f59e0b"></i> Rate &amp; Review Your Order</h2>
      <p style="font-size:13px;color:var(--mut);margin:0">Share your feedback — ratings automatically update the menu score!</p>

      <?php foreach ($items as $it):
        $fid = (int)($it['food_id'] ?? 0);
        if ($fid <= 0) continue;
        $nm  = $it['food_title'] ?? $it['title'] ?? 'Food Item';
        $rv  = $myReviews[$fid] ?? null;
        $curR = (int)($rv['rating'] ?? 0);
        $curC = (string)($rv['comment'] ?? '');
      ?>
        <form class="rv-card" data-food-id="<?= $fid ?>" data-order-id="<?= (int)$id ?>" data-rating="<?= $curR ?>">
          <div class="rv-head">
            <strong style="font-size:15px"><?= e($nm) ?></strong>
            <div class="rv-stars" role="group" aria-label="Star rating">
              <?php for ($s = 1; $s <= 5; $s++): ?>
                <button type="button" class="rv-star <?= $s <= $curR ? 'lit' : '' ?>" data-val="<?= $s ?>" aria-label="<?= $s ?> stars">
                  <i class="fa-solid fa-star"></i>
                </button>
              <?php endfor; ?>
            </div>
          </div>
          <textarea class="rv-ta" placeholder="How was the taste, packaging &amp; freshness? (optional)"><?= e($curC) ?></textarea>
          <div style="display:flex;align-items:center;margin-top:8px;flex-wrap:wrap;gap:6px">
            <button type="submit" class="btn sm"><?= $rv ? 'Update Review' : 'Submit Review' ?></button>
            <span class="rv-msg" style="color:#15803d"><?= $rv ? 'Saved (' . $curR . '/5)' : '' ?></span>
          </div>
        </form>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div>
</div>

<script>
(function () {
  <?php if ($isNew && !$cancelled): ?>
  toast('Order #<?= (int)$id ?> confirmed!');
  <?php endif; ?>

  var isTyping = false;
  document.addEventListener('click', function (ev) {
    var st = ev.target.closest('.rv-star');
    if (!st) return;
    var form = st.closest('.rv-card');
    var val  = parseInt(st.dataset.val, 10);
    form.dataset.rating = val;
    [].slice.call(form.querySelectorAll('.rv-star')).forEach(function (b) {
      b.classList.toggle('lit', parseInt(b.dataset.val, 10) <= val);
    });
  });

  [].slice.call(document.querySelectorAll('.rv-ta')).forEach(function (ta) {
    ta.addEventListener('focus', function () { isTyping = true; });
    ta.addEventListener('blur',  function () { isTyping = false; });
  });

  [].slice.call(document.querySelectorAll('.rv-card')).forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var rating = parseInt(form.dataset.rating, 10) || 0;
      var msgEl  = form.querySelector('.rv-msg');
      var btn    = form.querySelector('button[type="submit"]');
      if (rating < 1) {
        msgEl.style.color = '#b91c1c';
        msgEl.textContent = 'Please select 1 to 5 stars first.';
        return;
      }
      btn.disabled = true;
      var fd = new FormData();
      fd.append('csrf', csrfToken());
      fd.append('order_id', form.dataset.orderId);
      fd.append('food_id', form.dataset.foodId);
      fd.append('rating', rating);
      fd.append('comment', form.querySelector('.rv-ta').value.trim());

      fetch('review_api.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          btn.disabled = false;
          if (!d.ok) {
            msgEl.style.color = '#b91c1c';
            msgEl.textContent = d.msg || 'Could not save review.';
            return;
          }
          btn.textContent = 'Update Review';
          msgEl.style.color = '#15803d';
          msgEl.textContent = 'Saved (' + d.rating + '/5) · Avg: ' + d.avg_rating;
          toast('Thank you for your review!');
        })
        .catch(function () {
          btn.disabled = false;
          msgEl.style.color = '#b91c1c';
          msgEl.textContent = 'Network problem, try again.';
        });
    });
  });

  <?php if (!$cancelled && !$delivered): ?>
  // Auto-refresh live tracking status every 20 seconds (pauses while typing a review)
  setInterval(function () {
    if (!isTyping) window.location.reload();
  }, 20000);
  <?php endif; ?>
})();
</script>
<?php site_foot();