<?php
require 'checkout_lib.php';
require_login();

$st = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC");
$st->execute([(int)$_SESSION['user_id']]);
$orders = $st->fetchAll();

page_head('My Orders'); ?>
<h1>My Orders</h1>
<div class="card" style="overflow-x:auto">
<?php if (!$orders): ?>
  <p class="center" style="color:#777">You have no orders yet. <a href="foods.php" style="color:#ff4d00">Browse foods</a></p>
<?php else: ?>
  <table>
    <tr><th>Order</th><th>Date</th><th>Total</th><th>Payment</th><th>Payment status</th><th>Order status</th><th></th></tr>
    <?php foreach ($orders as $o): ?>
      <tr>
        <td>#<?= (int)$o['id'] ?></td>
        <td><?= e($o['created_at']) ?></td>
        <td><?= money($o['total_price']) ?></td>
        <td><?= e(method_label($o['payment_method'] ?? 'COD')) ?></td>
        <td><?= badge($o['payment_status'] ?? 'Unpaid') ?></td>
        <td><?= badge($o['status'] ?? 'Pending') ?></td>
        <td><a href="order_success.php?id=<?= (int)$o['id'] ?>" style="color:#ff4d00;font-weight:600">View</a></td>
      </tr>
    <?php endforeach; ?>
  </table>
<?php endif; ?>
</div>
<?php page_foot();
