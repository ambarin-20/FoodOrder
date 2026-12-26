<?php
require __DIR__ . '/admin_lib.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
$st->execute([$id]);
$order = $st->fetch();

if (!$order) {
    admin_head('Order not found', 'orders');
    echo '<div class="fo-panel fo-panel-pad" style="text-align:center;padding:48px 20px"><h2 style="margin:0 0 12px">Order not found</h2><a class="fo-btn primary" href="orders.php">Back to Orders</a></div>';
    admin_foot();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = $_POST['status'] ?? '';
    if (admin_update_order_status($pdo, $id, $new)) {
        $_SESSION['flash'] = 'Order ' . admin_order_code($id) . ' moved to: ' . $new;
    }
    header('Location: order.php?id=' . $id);
    exit;
}

$it = $pdo->prepare("
    SELECT oi.*, f.title, f.image_name
    FROM order_items oi
    LEFT JOIN foods f ON f.id = oi.food_id
    WHERE oi.order_id = ?
");
$it->execute([$id]);
$items = $it->fetchAll();

$status = trim((string)($order['status'] ?? 'Pending'));
if ($status === '') $status = 'Pending';

$nextMeta   = admin_order_next_meta($status);
$prevStatus = admin_order_prev_status($status);

$steps = [
    'Confirmed'        => ['Confirmed',        'fa-circle-check'],
    'Preparing'        => ['Preparing',        'fa-fire-burner'],
    'Ready'            => ['Ready',            'fa-bag-shopping'],
    'Out for Delivery' => ['Out for Delivery', 'fa-motorcycle'],
    'Delivered'        => ['Delivered',        'fa-house-circle-check'],
];
$stepKeys = array_keys($steps);
$curIdx   = ($status === 'Cancelled' || $status === 'Pending') ? -1 : (int)array_search($status, $stepKeys, true);

$tsHistory = [
    'Confirmed'        => $order['confirmed_at'] ?? null,
    'Preparing'        => $order['preparing_at'] ?? null,
    'Ready'            => $order['ready_at'] ?? null,
    'Out for Delivery' => $order['out_for_delivery_at'] ?? null,
    'Delivered'        => $order['delivered_at'] ?? null,
];

admin_head('Order ' . admin_order_code($id), 'orders'); ?>

<div style="margin-top:16px">
  <a href="orders.php" style="font-size:12.5px;color:var(--muted);display:inline-flex;align-items:center;gap:6px">
    <i class="fa-solid fa-arrow-left"></i> Back to Orders
  </a>
</div>

<div class="fo-head-row" style="margin-top:10px">
  <div>
    <h1 class="fo-title">
      <span class="mono"><?= admin_order_code((int)$order['id']) ?></span>
      <?= status_badge($status) ?>
      <?= status_badge((string)($order['payment_status'] ?? 'Unpaid')) ?>
    </h1>
    <p class="fo-sub">Placed on <?= e(!empty($order['created_at']) ? date('d M Y, g:i A', strtotime($order['created_at'])) : '') ?></p>
  </div>

  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <?php if ($prevStatus): ?>
      <form method="POST" style="margin:0">
        <?= csrf_field() ?>
        <input type="hidden" name="status" value="<?= e($prevStatus) ?>">
        <button type="submit" class="fo-btn ghost sm">
          <i class="fa-solid fa-rotate-left"></i> Back to <?= e($prevStatus) ?>
        </button>
      </form>
    <?php endif; ?>

    <?php if ($nextMeta): ?>
      <form method="POST" style="margin:0">
        <?= csrf_field() ?>
        <input type="hidden" name="status" value="<?= e($nextMeta['next']) ?>">
        <button type="submit" class="fo-btn primary">
          <i class="fa-solid <?= e($nextMeta['icon']) ?>"></i> <?= e($nextMeta['label']) ?>
        </button>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- 5-Step Progress Strip -->
<?php if ($status !== 'Cancelled'): ?>
<div class="fo-panel fo-panel-pad" style="margin-top:18px">
  <div style="display:grid;grid-template-columns:repeat(5,1fr);gap:10px;text-align:center">
    <?php $i = 0; foreach ($steps as $k => [$lbl, $ic]):
      $done = ($status === 'Delivered') ? true : ($i < $curIdx);
      $curr = ($status !== 'Delivered') && ($i === $curIdx);
      $col  = $done ? 'var(--green-tx)' : ($curr ? 'var(--accent)' : 'var(--muted)');
      $bg   = $done ? 'var(--green-bg)' : ($curr ? 'var(--accent-soft)' : 'var(--surface-2)');
      $bd   = $done ? 'var(--green-bd)' : ($curr ? 'var(--accent-border)' : 'var(--border)');
    ?>
      <div style="padding:12px 6px;border-radius:12px;border:1px solid <?= $bd ?>;background:<?= $bg ?>;color:<?= $col ?>">
        <i class="fa-solid <?= $ic ?>" style="font-size:18px;display:block;margin-bottom:5px"></i>
        <span style="font-size:11.5px;font-weight:600;display:block"><?= e($lbl) ?></span>
      </div>
    <?php $i++; endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="fo-two" style="margin-top:18px">
  <div class="fo-panel fo-panel-pad" style="margin-top:0">
    <div class="fo-panel-head"><h3>Customer &amp; Delivery</h3></div>
    <div class="fo-kv">
      <div><b>Name</b><span><?= e($order['full_name'] ?? '') ?></span></div>
      <div><b>Phone</b><span class="mono"><?= e($order['phone'] ?? '') ?></span></div>
      <div><b>Email</b><span><?= e($order['email'] ?? '') ?></span></div>
      <?php if (!empty($order['delivery_area'])): ?>
        <div><b>Location</b><span><?= e($order['delivery_area']) ?></span></div>
      <?php endif; ?>
      <?php if (!empty($order['eta_minutes'])): ?>
        <div><b>Estimated ETA</b><span style="color:var(--accent);font-weight:600"><?= e($order['eta_minutes']) ?></span></div>
      <?php endif; ?>
      <div><b>Address</b><span><?= nl2br(e($order['address'] ?? '')) ?></span></div>
      <div><b>Payment</b><span><?= e($order['payment_method'] ?? 'COD') ?> &middot; <?= status_badge((string)($order['payment_status'] ?? 'Unpaid')) ?></span></div>
    </div>
  </div>

  <div class="fo-panel fo-panel-pad" style="margin-top:0">
    <div class="fo-panel-head"><h3>Dispatch Control</h3></div>
    <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <?= csrf_field() ?>
      <select name="status" class="fo-select" style="flex:1;min-width:180px">
        <?php foreach (ORDER_STATUSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $s === $status ? 'selected' : '' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="fo-btn primary" type="submit">Save Status</button>
    </form>
    <p style="font-size:12px;color:var(--muted);margin:12px 0 0;line-height:1.5">
      Setting a Cash on Delivery order to <strong>Delivered</strong> automatically marks payment as <strong>Paid</strong> and updates the customer tracker.
    </p>

    <?php if (array_filter($tsHistory)): ?>
      <div style="margin-top:16px;padding-top:12px;border-top:1px solid var(--border);font-size:12px;color:var(--muted)">
        <strong style="color:var(--text);display:block;margin-bottom:6px">Stage Timestamps</strong>
        <?php foreach ($tsHistory as $lbl => $ts): if (!$ts) continue; ?>
          <div style="display:flex;justify-content:space-between;padding:3px 0">
            <span><?= e($lbl) ?></span>
            <span class="mono"><?= e(date('d M Y, g:i A', strtotime($ts))) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Items Table -->
<div class="fo-panel" style="margin-top:18px">
  <div class="fo-panel-pad" style="padding-bottom:8px"><h3 style="margin:0;font-size:15.5px">Ordered Items</h3></div>
  <div class="fo-table-wrap">
    <table class="fo-table">
      <thead>
        <tr>
          <th style="width:68px"></th>
          <th>Dish</th>
          <th>Unit Price</th>
          <th>Qty</th>
          <th style="text-align:right">Line Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it):
          $qty  = (int)($it['quantity'] ?? $it['qty'] ?? 1);
          $prc  = (float)($it['price'] ?? $it['unit_price'] ?? 0);
          $line = (float)($it['total'] ?? $it['line_total'] ?? $it['subtotal'] ?? ($prc * $qty));
          $img  = trim((string)($it['image_name'] ?? ''));
        ?>
          <tr>
            <td>
              <?php if ($img !== '' && is_file(__DIR__ . '/../img/food/' . $img)): ?>
                <img src="../img/food/<?= e($img) ?>" alt="" style="width:46px;height:46px;border-radius:10px;object-fit:cover;display:block">
              <?php else: ?>
                <div style="width:46px;height:46px;border-radius:10px;background:var(--surface-2);display:flex;align-items:center;justify-content:center;font-size:20px"><?= admin_food_emoji($it['title'] ?? '') ?></div>
              <?php endif; ?>
            </td>
            <td><strong style="color:var(--text)"><?= e($it['title'] ?? ('Item #' . ($it['food_id'] ?? ''))) ?></strong></td>
            <td class="mono"><?= tk($prc) ?></td>
            <td><?= $qty ?></td>
            <td class="mono" style="text-align:right;font-weight:600;color:var(--text)"><?= tk($line) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="fo-table-foot" style="font-size:13.5px">
    <div>
      <?php if (!empty($order['discount_amount']) && (float)$order['discount_amount'] > 0): ?>
        <?php if (!empty($order['subtotal_amount'])): ?>
          <span>Subtotal: <span class="mono"><?= tk($order['subtotal_amount']) ?></span></span>
          <span class="fo-dot-sep"></span>
        <?php endif; ?>
        <span style="color:var(--green-tx);font-weight:600">Discount saved: &minus; <?= tk($order['discount_amount']) ?></span>
      <?php endif; ?>
    </div>
    <strong class="mono" style="font-size:17px;color:var(--accent)">Total: <?= tk($order['total_price'] ?? 0) ?></strong>
  </div>
</div>

<?php admin_foot();