<?php
require __DIR__ . '/admin_lib.php';
require_admin();

$status = $_GET['status'] ?? '';
$q      = trim($_GET['q'] ?? '');

$where = []; $args = [];
if (in_array($status, ORDER_STATUSES, true)) { $where[] = 'status = ?'; $args[] = $status; }
if ($q !== '') {
    $where[] = '(full_name LIKE ? OR phone LIKE ? OR id = ?)';
    $args[] = '%' . $q . '%';
    $args[] = '%' . $q . '%';
    $args[] = ctype_digit($q) ? (int)$q : 0;
}
$sql = "SELECT * FROM orders" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY id DESC LIMIT 200";
$st = $pdo->prepare($sql);
$st->execute($args);
$orders = $st->fetchAll();

$counts = $pdo->query("SELECT status, COUNT(*) FROM orders GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$all = array_sum($counts);

admin_head('Orders', 'orders'); ?>
<h1>Orders</h1>

<div class="tabs">
  <a href="orders.php" class="<?= $status === '' ? 'on' : '' ?>">All (<?= (int)$all ?>)</a>
  <?php foreach (ORDER_STATUSES as $s): ?>
    <a href="orders.php?status=<?= urlencode($s) ?>" class="<?= $status === $s ? 'on' : '' ?>"><?= e($s) ?> (<?= (int)($counts[$s] ?? 0) ?>)</a>
  <?php endforeach; ?>
</div>

<form method="GET" style="margin-bottom:16px">
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <input type="text" name="q" placeholder="Search name, phone or order number" value="<?= e($q) ?>" style="min-width:260px">
  <button class="btn small" type="submit">Search</button>
</form>

<div class="card">
<?php if (!$orders): ?>
  <p style="color:#888">No orders found.</p>
<?php else: ?>
  <table>
    <tr><th>Order</th><th>Customer</th><th>Phone</th><th>Total</th><th>Payment</th><th>Status</th><th>Date</th><th></th></tr>
    <?php foreach ($orders as $o): ?>
      <tr>
        <td>#<?= (int)$o['id'] ?></td>
        <td><?= e($o['full_name']) ?></td>
        <td><?= e($o['phone']) ?></td>
        <td><?= tk($o['total_price']) ?></td>
        <td><?= e($o['payment_method']) ?> <?= status_badge($o['payment_status']) ?></td>
        <td><?= status_badge($o['status']) ?></td>
        <td><?= e($o['created_at']) ?></td>
        <td><a class="btn small" href="order.php?id=<?= (int)$o['id'] ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
  </table>
<?php endif; ?>
</div>
<?php admin_foot();