<?php
require 'checkout_lib.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
$st->execute([$id, (int)$_SESSION['user_id']]);
$order = $st->fetch();

if (!$order) {
    page_head('Order not found'); ?>
    <div class="card center"><h2>Order not found.</h2><a class="btn" href="my_orders.php">My Orders</a></div>
    <?php page_foot(); exit;
}

// order is confirmed (COD) or paid -> empty the cart
if ($order['payment_method'] === 'COD' || $order['payment_status'] === 'Paid') {
    unset($_SESSION['cart']);
}

$it = $pdo->prepare("SELECT oi.*, f.title FROM order_items oi LEFT JOIN foods f ON f.id = oi.food_id WHERE oi.order_id = ?");
$it->execute([$id]);
$items = $it->fetchAll();

$ok = ($order['payment_method'] === 'COD' || $order['payment_status'] === 'Paid');

page_head('Order #' . $id); ?>
<div class="card" style="max-width:720px;margin:0 auto">
  <div class="center">
    <div class="big-icon <?= $ok ? 'ok' : 'bad' ?>"><i class="fa-solid <?= $ok ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i></div>
    <h2 style="margin:0 0 6px"><?= $ok ? 'Thank you! Your order is placed.' : 'Payment not completed' ?></h2>
    <p style="color:#777;margin:0 0 20px">Order #<?= (int)$order['id'] ?> &middot; <?= e($order['created_at']) ?></p>
  </div>

  <table>
    <tr><th>Item</th><th>Qty</th><th style="text-align:right">Total</th></tr>
    <?php foreach ($items as $i): ?>
      <tr><td><?= e($i['title'] ?? 'Item #' . $i['food_id']) ?></td><td><?= (int)$i['quantity'] ?></td>
          <td style="text-align:right"><?= money($i['total']) ?></td></tr>
    <?php endforeach; ?>
    <tr><td colspan="2"><b>Total</b></td><td style="text-align:right"><b><?= money($order['total_price']) ?></b></td></tr>
  </table>

  <div style="margin-top:18px;font-size:14px;line-height:2">
    <div><b>Payment method:</b> <?= e(method_label($order['payment_method'])) ?></div>
    <div><b>Payment status:</b> <?= badge($order['payment_status']) ?>
      <?php if ($order['payment_method'] === 'COD'): ?><small style="color:#777"> (pay cash on delivery)</small><?php endif; ?></div>
    <div><b>Order status:</b> <?= badge($order['status']) ?></div>
    <?php if (!empty($order['bank_tran_id'])): ?><div><b>Transaction ID:</b> <?= e($order['bank_tran_id']) ?></div><?php endif; ?>
    <div><b>Deliver to:</b> <?= e($order['full_name']) ?>, <?= e($order['phone']) ?><br><?= nl2br(e($order['address'])) ?></div>
  </div>

  <div class="actions">
    <a class="btn" href="index.php">Continue Shopping</a>
    <a class="btn ghost" href="my_orders.php">My Orders</a>
  </div>
</div>
<?php page_foot();
