<?php
require __DIR__ . '/admin_lib.php';
require_admin();

$orderCounts     = admin_order_counts($pdo);
$totalOrders     = $orderCounts['all'];
$activeOrders    = $orderCounts['active'];
$deliveredOrders = $orderCounts['delivered'];
$counts          = $orderCounts['statuses'];

$revenue = 0.0;
try {
    $revenue = (float)$pdo->query("SELECT COALESCE(SUM(total_price),0) FROM orders WHERE payment_status = 'Paid'")->fetchColumn();
} catch (Throwable $ex) {
    $revenue = (float)$pdo->query("SELECT COALESCE(SUM(total_price),0) FROM orders WHERE status = 'Delivered'")->fetchColumn();
}

$activeFoods = 0; $discFoods = 0;
try {
    $activeFoods = (int)$pdo->query("SELECT COUNT(*) FROM foods WHERE active = 'Yes'")->fetchColumn();
    if (admin_has_col($pdo, 'foods', 'discount_percent')) {
        $discFoods = (int)$pdo->query("SELECT COUNT(*) FROM foods WHERE active = 'Yes' AND discount_percent > 0")->fetchColumn();
    }
} catch (Throwable $ex) {}

$revCount = 0; $avgRating = 0.0;
if (admin_has_table($pdo, 'food_reviews')) {
    $rs = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(ROUND(AVG(rating),1),0) AS avg_r FROM food_reviews")->fetch();
    $revCount  = (int)($rs['cnt'] ?? 0);
    $avgRating = (float)($rs['avg_r'] ?? 0);
}

$recent = $pdo->query("SELECT * FROM orders ORDER BY id DESC LIMIT 12")->fetchAll();

// Preload item counts for recent orders (no N+1)
$itemMeta = [];
if ($recent && admin_has_table($pdo, 'order_items')) {
    $ids = array_map(fn($o) => (int)$o['id'], $recent);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $qCol = admin_has_col($pdo, 'order_items', 'quantity') ? 'oi.quantity' : '1';
    $st = $pdo->prepare("
        SELECT oi.order_id, SUM($qCol) AS qty, GROUP_CONCAT(DISTINCT f.title SEPARATOR ', ') AS titles
        FROM order_items oi
        LEFT JOIN foods f ON f.id = oi.food_id
        WHERE oi.order_id IN ($in)
        GROUP BY oi.order_id
    ");
    $st->execute($ids);
    foreach ($st->fetchAll() as $r) {
        $itemMeta[(int)$r['order_id']] = $r;
    }
}

admin_head('Dashboard', 'index'); ?>

<div class="fo-head-row">
  <div>
    <h1 class="fo-title">Overview</h1>
    <p class="fo-sub">Live order pipeline — advance any order right from the table with a single click.</p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="fo-btn ghost sm" href="foods.php"><i class="fa-solid fa-percent"></i> Manage Discounts</a>
    <a class="fo-btn primary sm" href="orders.php"><i class="fa-solid fa-bag-shopping"></i> Open Order Center</a>
  </div>
</div>

<!-- KPI Strip -->
<section class="fo-kpis">
  <div class="fo-kpi">
    <div class="fo-kpi-top"><span>Paid Revenue</span><span class="fo-kpi-ic"><i class="fa-solid fa-bangladeshi-taka-sign"></i></span></div>
    <b data-kpi="revenue"><?= tk($revenue) ?></b>
    <small data-kpi="delivered"><?= $deliveredOrders ?> delivered orders</small>
  </div>
  <div class="fo-kpi">
    <div class="fo-kpi-top"><span>Active Orders</span><span class="fo-kpi-ic"><i class="fa-solid fa-motorcycle"></i></span></div>
    <b data-kpi="active"><?= $activeOrders ?></b>
    <small>Out of <?= $totalOrders ?> total orders</small>
  </div>
  <div class="fo-kpi">
    <div class="fo-kpi-top"><span>Active Dishes</span><span class="fo-kpi-ic"><i class="fa-solid fa-utensils"></i></span></div>
    <b><?= $activeFoods ?></b>
    <small><?= $discFoods ?> currently discounted</small>
  </div>
  <div class="fo-kpi">
    <div class="fo-kpi-top"><span>Customer Reviews</span><span class="fo-kpi-ic"><i class="fa-solid fa-star"></i></span></div>
    <b><?= $revCount > 0 ? number_format($avgRating, 1) . ' &#9733;' : '&mdash;' ?></b>
    <small><?= $revCount ?> submitted reviews</small>
  </div>
</section>

<!-- Order Pipeline Quick Chips -->
<div class="fo-panel fo-panel-pad" style="margin-top:16px">
  <div class="fo-panel-head" style="margin-bottom:10px">
    <h3>Order Pipeline</h3>
    <a href="orders.php" style="font-size:12px;color:var(--accent);font-weight:600">View all &rarr;</a>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <?php foreach (ORDER_STATUSES as $st): $c = (int)($counts[$st] ?? 0); ?>
      <a href="orders.php?status=<?= urlencode($st) ?>" style="display:inline-flex;align-items:center;gap:8px;padding:7px 12px;border-radius:12px;border:1px solid var(--border);background:var(--surface-2);font-size:12.5px">
        <?= status_badge($st) ?>
        <strong style="color:var(--text)" data-status-count="<?= e($st) ?>"><?= $c ?></strong>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<!-- Recent Orders Table -->
<section class="fo-controls">
  <div class="fo-segbar" id="ovTabs">
    <button type="button" class="on" data-tab="All">All</button>
    <button type="button" data-tab="Active">Active</button>
    <button type="button" data-tab="Pending">Pending</button>
    <button type="button" data-tab="Preparing">Preparing</button>
    <button type="button" data-tab="Out for Delivery">Out for Delivery</button>
    <button type="button" data-tab="Delivered">Delivered</button>
  </div>
  <div class="fo-search">
    <i class="fa-solid fa-magnifying-glass"></i>
    <input type="text" id="ovSearch" placeholder="Filter order, customer, area...">
  </div>
</section>

<div class="fo-panel">
  <div class="fo-table-wrap">
    <table class="fo-table" id="ovTable" data-active-tab="All">
      <thead>
        <tr>
          <th>Order ID</th>
          <th>Customer &amp; Items</th>
          <th>Location / ETA</th>
          <th>Total</th>
          <th>Payment</th>
          <th>Status</th>
          <th style="text-align:right">Quick Action</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$recent): ?>
        <tr><td colspan="7" style="text-align:center;padding:34px;color:var(--muted)">No orders yet.</td></tr>
      <?php else: foreach ($recent as $o):
        $oid    = (int)$o['id'];
        $status = trim((string)($o['status'] ?? 'Pending'));
        if ($status === '') $status = 'Pending';
        $meta   = $itemMeta[$oid] ?? null;
        $qtySum = (int)($meta['qty'] ?? 0);
        $titles = trim((string)($meta['titles'] ?? ''));
        $area   = trim((string)($o['delivery_area'] ?? ''));
        $eta    = trim((string)($o['eta_minutes'] ?? ''));
        $disc   = (float)($o['discount_amount'] ?? 0);
        $baseTx = strtolower(admin_order_code($oid) . ' ' . $oid . ' ' . ($o['full_name'] ?? '') . ' ' . ($o['phone'] ?? '') . ' ' . $area . ' ' . $titles);
        $hay    = $baseTx . ' ' . strtolower($status);
      ?>
        <tr data-order-id="<?= $oid ?>"
            data-status-case="exact"
            data-status="<?= e($status) ?>"
            data-text-base="<?= e($baseTx) ?>"
            data-text="<?= e($hay) ?>">
          <td>
            <a href="order.php?id=<?= $oid ?>" class="mono" style="font-weight:600;color:var(--text)"><?= admin_order_code($oid) ?></a>
            <div style="font-size:11px;color:var(--muted)"><?= e(!empty($o['created_at']) ? date('d M, g:i A', strtotime($o['created_at'])) : '') ?></div>
          </td>
          <td>
            <strong style="color:var(--text)"><?= e($o['full_name']) ?></strong>
            <div style="font-size:11.5px;color:var(--muted);max-width:240px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
              <?= $qtySum > 0 ? $qtySum . ' item' . ($qtySum > 1 ? 's' : '') : '' ?><?= $titles ? ' &middot; ' . e($titles) : e($o['phone'] ?? '') ?>
            </div>
          </td>
          <td>
            <span style="color:var(--text)"><?= e($area !== '' ? $area : 'Dhaka') ?></span>
            <?php if ($eta !== ''): ?><div style="font-size:11px;color:var(--muted)"><?= e($eta) ?></div><?php endif; ?>
          </td>
          <td>
            <strong class="mono" style="color:var(--text)"><?= tk($o['total_price']) ?></strong>
            <?php if ($disc > 0): ?><div style="font-size:11px;color:var(--green-tx)">Saved <?= tk($disc) ?></div><?php endif; ?>
          </td>
          <td>
            <div style="font-size:11px;color:var(--muted);margin-bottom:3px"><?= e($o['payment_method'] ?? 'COD') ?></div>
            <span class="pay-badge-slot"><?= status_badge((string)($o['payment_status'] ?? 'Unpaid')) ?></span>
          </td>
          <td class="col-status"><?= status_badge($status) ?></td>
          <td class="col-action" style="text-align:right">
            <?= admin_order_action_buttons($oid, $status) ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <div class="fo-table-foot">
    <span id="ovCount">Showing <?= count($recent) ?> recent orders</span>
    <a href="orders.php" style="color:var(--accent);font-weight:600">Open full Orders &amp; Bulk Dispatch &rarr;</a>
  </div>
</div>

<script>
(function(){
  var tab = 'All';
  var ovTable = document.getElementById('ovTable');
  var qEl  = document.getElementById('ovSearch');
  var rows = [].slice.call(document.querySelectorAll('#ovTable tbody tr[data-status]'));
  var cnt  = document.getElementById('ovCount');

  function apply(){
    var q = (qEl ? qEl.value : '').trim().toLowerCase(), n = 0;
    if (ovTable) ovTable.setAttribute('data-active-tab', tab);
    rows.forEach(function(tr){
      tr.classList.remove('fo-row-moved');
      var st = (tr.dataset.status || '').toLowerCase();
      var okTab = (tab === 'All') || (tab === 'Active' ? (st !== 'delivered' && st !== 'cancelled') : st === tab.toLowerCase());
      var okQ = !q || (tr.dataset.text || '').indexOf(q) !== -1;
      var show = okTab && okQ;
      tr.style.display = show ? '' : 'none';
      if (show) n++;
    });
    if (cnt) cnt.textContent = 'Showing ' + n + ' of ' + rows.length + ' recent orders';
  }
  [].slice.call(document.querySelectorAll('#ovTabs button')).forEach(function(b){
    b.addEventListener('click', function(){
      [].slice.call(document.querySelectorAll('#ovTabs button')).forEach(function(x){ x.classList.remove('on'); });
      b.classList.add('on');
      tab = b.dataset.tab;
      apply();
    });
  });
  if (qEl) qEl.addEventListener('input', apply);
})();
</script>
<?php admin_foot();