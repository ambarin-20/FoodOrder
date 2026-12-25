<?php
require __DIR__ . '/admin_lib.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
$st->execute([$id]);
$order = $st->fetch();

if (!$order) {
    admin_head('Order not found', 'orders');
    echo '<div class="card"><h2>Order not found.</h2><a class="btn" href="orders.php">Back to orders</a></div>';
    admin_foot();
    exit;
}

/* ---------- change the order status ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = $_POST['status'] ?? '';

    if (in_array($new, ORDER_STATUSES, true) && $new !== $order['status']) {
        $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?")->execute([$new, $id]);

        if ($order['payment_method'] === 'COD') {
            if ($new === 'Delivered') {
                // cash was collected at the door
                $pdo->prepare("UPDATE orders SET payment_status = 'Paid', paid_at = NOW() WHERE id = ?")->execute([$id]);
            } elseif ($new === 'Cancelled' && $order['payment_status'] === 'Unpaid') {
                $pdo->prepare("UPDATE orders SET payment_status = 'Cancelled' WHERE id = ?")->execute([$id]);
            } elseif ($order['status'] === 'Delivered') {
                // moved back from Delivered -> not paid any more
                $pdo->prepare("UPDATE orders SET payment_status = 'Unpaid', paid_at = NULL WHERE id = ?")->execute([$id]);
            }
        }
        $_SESSION['flash'] = 'Order #' . $id . ' is now: ' . $new;
    }
    header('Location: order.php?id=' . $id);
    exit;
}

$it = $pdo->prepare("SELECT oi.*, f.title, f.image_name FROM order_items oi
                     LEFT JOIN foods f ON f.id = oi.food_id WHERE oi.order_id = ?");
$it->execute([$id]);
$items = $it->fetchAll();

admin_head('Order #' . $id, 'orders'); ?>
<h1>Order #<?= (int)$order['id'] ?> <?= status_badge($order['status']) ?></h1>

<div class="two">
  <div class="card">
    <h3>Customer &amp; delivery</h3>
    <div class="kv">
      <div><b>Name</b> <?= e($order['full_name']) ?></div>
      <div><b>Phone</b> <?= e($order['phone']) ?></div>
      <div><b>Email</b> <?= e($order['email']) ?></div>
      <div><b>Address</b> <?= nl2br(e($order['address'])) ?></div>
      <div><b>Placed on</b> <?= e($order['created_at']) ?></div>
      <div><b>Payment method</b> <?= e($order['payment_method']) ?></div>
      <div><b>Payment status</b> <?= status_badge($order['payment_status']) ?></div>
    </div>
  </div>

  <div class="card">
    <h3>Update status</h3>
    <form method="POST">
      <?= csrf_field() ?>
      <select name="status">
        <?php foreach (ORDER_STATUSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $s === $order['status'] ? 'selected' : '' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn" type="submit">Save</button>
    </form>
    <p style="font-size:13px;color:#888;margin-top:14px">
      Choosing <b>Delivered</b> on a Cash on Delivery order marks it as <b>Paid</b> automatically.
    </p>
  </div>
</div>

<div class="card">
  <h3>Items</h3>
  <table>
    <tr><th></th><th>Food</th><th>Price</th><th>Qty</th><th style="text-align:right">Total</th></tr>
    <?php foreach ($items as $i): ?>
      <tr>
        <td style="width:60px"><?php if (!empty($i['image_name'])): ?><img src="../img/food/<?= e($i['image_name']) ?>" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:8px"><?php endif; ?></td>
        <td><?= e($i['title'] ?? 'Item #' . $i['food_id']) ?></td>
        <td><?= tk($i['price']) ?></td>
        <td><?= (int)$i['quantity'] ?></td>
        <td style="text-align:right"><?= tk($i['total']) ?></td>
      </tr>
    <?php endforeach; ?>
    <tr><td colspan="4"><b>Order total</b></td><td style="text-align:right"><b><?= tk($order['total_price']) ?></b></td></tr>
  </table>
</div>

<a class="btn ghost" href="orders.php">&larr; Back to orders</a>
<?php admin_foot();