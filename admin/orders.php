<?php
require __DIR__ . '/admin_lib.php';
require_admin();

/* ---------- Handle POST actions (Bulk Status / CSV Export) BEFORE HTML ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $ids    = array_values(array_unique(array_filter(array_map('intval', $_POST['order_ids'] ?? []), fn($v) => $v > 0)));

    if ($action === 'bulk_status') {
        $newStatus = $_POST['bulk_status'] ?? '';
        if (!$ids) {
            $_SESSION['flash_err'] = 'Please select at least one order first.';
        } elseif (!in_array($newStatus, ORDER_STATUSES, true)) {
            $_SESSION['flash_err'] = 'Invalid status selected.';
        } else {
            $changed = 0;
            foreach ($ids as $oid) {
                if (admin_update_order_status($pdo, $oid, $newStatus)) $changed++;
            }
            $_SESSION['flash'] = $changed > 0
                ? "Updated $changed order(s) to: $newStatus"
                : "Selected order(s) were already set to: $newStatus";
        }
        $back = $_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '';
        header('Location: orders.php' . $back);
        exit;
    }

    if ($action === 'export_csv') {
        $csvSafe = function ($v): string {
            $s = (string)$v;
            if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s)) $s = "'" . $s;
            return $s;
        };

        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $pdo->prepare("SELECT * FROM orders WHERE id IN ($in) ORDER BY id DESC");
            $st->execute($ids);
        } else {
            $st = $pdo->query("SELECT * FROM orders ORDER BY id DESC LIMIT 500");
        }
        $exportRows = $st->fetchAll();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="foodorder-orders-' . date('Y-m-d-His') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Order Code', 'Customer', 'Phone', 'Email', 'Location', 'ETA', 'Address', 'Total (BDT)', 'Discount (BDT)', 'Payment Method', 'Payment Status', 'Order Status', 'Placed At']);
        foreach ($exportRows as $r) {
            fputcsv($out, [
                $csvSafe(admin_order_code((int)$r['id'])),
                $csvSafe($r['full_name'] ?? ''),
                $csvSafe($r['phone'] ?? ''),
                $csvSafe($r['email'] ?? ''),
                $csvSafe($r['delivery_area'] ?? 'Dhaka'),
                $csvSafe($r['eta_minutes'] ?? ''),
                $csvSafe(str_replace(["\r", "\n"], ' ', (string)($r['address'] ?? ''))),
                number_format((float)($r['total_price'] ?? 0), 2, '.', ''),
                number_format((float)($r['discount_amount'] ?? 0), 2, '.', ''),
                $csvSafe($r['payment_method'] ?? 'COD'),
                $csvSafe($r['payment_status'] ?? 'Unpaid'),
                $csvSafe($r['status'] ?? 'Pending'),
                $csvSafe($r['created_at'] ?? ''),
            ]);
        }
        fclose($out);
        exit;
    }
}

/* ---------- Fetch & filter orders ---------- */
$status = $_GET['status'] ?? 'All';
$q      = trim((string)($_GET['q'] ?? ''));

$where = []; $args = [];
if ($status === 'Active') {
    $where[] = "COALESCE(NULLIF(status,''),'Pending') NOT IN ('Delivered','Cancelled')";
} elseif (in_array($status, ORDER_STATUSES, true)) {
    $where[] = "COALESCE(NULLIF(status,''),'Pending') = ?";
    $args[]  = $status;
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $cleanNum = preg_replace('/[^0-9]/', '', $q);
    $orParts = ['full_name LIKE ?', 'phone LIKE ?', 'email LIKE ?', 'address LIKE ?'];
    array_push($args, $like, $like, $like, $like);
    if (admin_has_col($pdo, 'orders', 'delivery_area')) {
        $orParts[] = 'delivery_area LIKE ?';
        $args[] = $like;
    }
    if ($cleanNum !== '') {
        $orParts[] = 'id = ?';
        $args[] = (int)$cleanNum;
    }
    $where[] = '(' . implode(' OR ', $orParts) . ')';
}

$sql = "SELECT * FROM orders" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY id DESC LIMIT 200";
$st = $pdo->prepare($sql);
$st->execute($args);
$orders = $st->fetchAll();

// Preload item counts & titles
$itemMeta = [];
if ($orders && admin_has_table($pdo, 'order_items')) {
    $ids = array_map(fn($o) => (int)$o['id'], $orders);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $qCol = admin_has_col($pdo, 'order_items', 'quantity') ? 'oi.quantity' : '1';
    $ist = $pdo->prepare("
        SELECT oi.order_id, SUM($qCol) AS qty, GROUP_CONCAT(DISTINCT f.title SEPARATOR ', ') AS titles
        FROM order_items oi
        LEFT JOIN foods f ON f.id = oi.food_id
        WHERE oi.order_id IN ($in)
        GROUP BY oi.order_id
    ");
    $ist->execute($ids);
    foreach ($ist->fetchAll() as $r) {
        $itemMeta[(int)$r['order_id']] = $r;
    }
}

$counts   = admin_order_counts($pdo);
$allCount = $counts['all'];
$actCount = $counts['active'];
$stCounts = $counts['statuses'];

$tabs = [
    ['key' => 'All',              'label' => 'All',        'count' => $allCount],
    ['key' => 'Active',           'label' => 'Active',     'count' => $actCount],
    ['key' => 'Pending',          'label' => 'Pending',    'count' => $stCounts['Pending']],
    ['key' => 'Confirmed',        'label' => 'Confirmed',  'count' => $stCounts['Confirmed']],
    ['key' => 'Preparing',        'label' => 'Preparing',  'count' => $stCounts['Preparing']],
    ['key' => 'Ready',            'label' => 'Ready',      'count' => $stCounts['Ready']],
    ['key' => 'Out for Delivery', 'label' => 'On the way', 'count' => $stCounts['Out for Delivery']],
    ['key' => 'Delivered',        'label' => 'Delivered',  'count' => $stCounts['Delivered']],
    ['key' => 'Cancelled',        'label' => 'Cancelled',  'count' => $stCounts['Cancelled']],
];

admin_head('Orders', 'orders'); ?>

<div class="fo-head-row">
  <div>
    <h1 class="fo-title">Orders</h1>
    <p class="fo-sub">Click the stage button on any row to move it forward instantly — undo anytime with one click.</p>
  </div>
  <form method="POST" style="margin:0">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="export_csv">
    <button type="submit" class="fo-btn ghost sm"><i class="fa-solid fa-file-csv"></i> Export CSV</button>
  </form>
</div>

<!-- Segmented Tabs + Search -->
<section class="fo-controls">
  <div class="fo-segbar" role="tablist" aria-label="Order status filters">
    <?php foreach ($tabs as $t):
      $href = 'orders.php?status=' . urlencode($t['key']) . ($q !== '' ? '&q=' . urlencode($q) : '');
    ?>
      <a href="<?= e($href) ?>" class="<?= $status === $t['key'] ? 'on' : '' ?>">
        <span><?= e($t['label']) ?></span>
        <span class="fo-seg-cnt" data-status-count="<?= e($t['key']) ?>"><?= $t['count'] ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <form method="GET" class="fo-search" style="margin:0">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <i class="fa-solid fa-magnifying-glass"></i>
    <input type="text" id="ordSearch" name="q" value="<?= e($q) ?>" placeholder="Search ID, name, phone, area...">
  </form>
</section>

<!-- Bulk Selection & Table Form -->
<form method="POST" id="bulkForm">
  <?= csrf_field() ?>

  <div class="fo-bulk" id="bulkBar">
    <div class="fo-bulk-left">
      <span class="fo-bulk-badge" id="bulkCount">0</span>
      <span id="bulkLabel">0 orders selected</span>
    </div>
    <div class="fo-bulk-actions">
      <button type="button" class="fo-btn ghost sm" id="bulkClear">Clear</button>
      <select name="bulk_status" class="fo-select-inline" aria-label="New status">
        <?php foreach (ORDER_STATUSES as $s): ?>
          <option value="<?= e($s) ?>"><?= e($s) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" name="action" value="bulk_status" class="fo-btn primary sm">
        <i class="fa-solid fa-check"></i> Update Selected
      </button>
      <button type="submit" name="action" value="export_csv" class="fo-btn ghost sm">
        <i class="fa-solid fa-download"></i> Export Selected
      </button>
    </div>
  </div>

  <div class="fo-panel">
    <div class="fo-table-wrap">
      <table class="fo-table" id="ordersTable" data-active-tab="<?= e($status) ?>">
        <thead>
          <tr>
            <th style="width:44px;padding-left:16px"><input type="checkbox" class="fo-cb" id="chkAll" aria-label="Select all orders"></th>
            <th class="sortable" data-sort="id">Order ID <i class="fa-solid fa-sort s-ic"></i></th>
            <th class="sortable" data-sort="name">Customer &amp; Items <i class="fa-solid fa-sort s-ic"></i></th>
            <th class="sortable" data-sort="area">Location / ETA <i class="fa-solid fa-sort s-ic"></i></th>
            <th class="sortable" data-sort="total">Total <i class="fa-solid fa-sort s-ic"></i></th>
            <th class="sortable" data-sort="pay">Payment <i class="fa-solid fa-sort s-ic"></i></th>
            <th class="sortable" data-sort="status">Status <i class="fa-solid fa-sort s-ic"></i></th>
            <th style="text-align:right;padding-right:16px">Quick Action</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$orders): ?>
          <tr>
            <td colspan="8" style="text-align:center;padding:48px 18px;color:var(--muted)">
              <i class="fa-solid fa-sliders" style="font-size:22px;opacity:.5;display:block;margin-bottom:8px"></i>
              No orders found for the current filter.
              <?php if ($status !== 'All' || $q !== ''): ?>
                <div style="margin-top:10px"><a href="orders.php" style="color:var(--accent);font-weight:600;text-decoration:underline">Reset all filters</a></div>
              <?php endif; ?>
            </td>
          </tr>
        <?php else: foreach ($orders as $o):
          $oid    = (int)$o['id'];
          $stVal  = trim((string)($o['status'] ?? 'Pending'));
          if ($stVal === '') $stVal = 'Pending';
          $payVal = trim((string)($o['payment_status'] ?? 'Unpaid'));
          if ($payVal === '') $payVal = 'Unpaid';
          $area   = trim((string)($o['delivery_area'] ?? ''));
          $eta    = trim((string)($o['eta_minutes'] ?? ''));
          $disc   = (float)($o['discount_amount'] ?? 0);
          $meta   = $itemMeta[$oid] ?? null;
          $qtySum = (int)($meta['qty'] ?? 0);
          $titles = trim((string)($meta['titles'] ?? ''));
        ?>
          <tr class="ord-row"
              data-order-id="<?= $oid ?>"
              data-id="<?= $oid ?>"
              data-name="<?= e(strtolower($o['full_name'] ?? '')) ?>"
              data-area="<?= e(strtolower($area ?: 'dhaka')) ?>"
              data-total="<?= (float)($o['total_price'] ?? 0) ?>"
              data-pay="<?= e(strtolower($payVal)) ?>"
              data-status="<?= e(strtolower($stVal)) ?>">
            <td style="padding-left:16px">
              <input type="checkbox" class="fo-cb row-cb" name="order_ids[]" value="<?= $oid ?>" aria-label="Select order <?= $oid ?>">
            </td>
            <td>
              <a href="order.php?id=<?= $oid ?>" class="mono" style="font-weight:600;color:var(--text)"><?= admin_order_code($oid) ?></a>
              <div style="font-size:11px;color:var(--muted)"><?= e(!empty($o['created_at']) ? date('d M Y, g:i A', strtotime($o['created_at'])) : '') ?></div>
            </td>
            <td>
              <strong style="color:var(--text)"><?= e($o['full_name'] ?? '') ?></strong>
              <span style="font-size:11px;color:var(--muted);margin-left:6px" class="mono"><?= e($o['phone'] ?? '') ?></span>
              <?php if ($titles !== ''): ?>
                <div style="font-size:11.5px;color:var(--muted);max-width:240px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                  <?= $qtySum ?> item<?= $qtySum > 1 ? 's' : '' ?> &middot; <?= e($titles) ?>
                </div>
              <?php endif; ?>
            </td>
            <td>
              <span style="color:var(--text);font-weight:500"><?= e($area !== '' ? $area : 'Dhaka') ?></span>
              <?php if ($eta !== ''): ?>
                <div style="font-size:11px;color:var(--muted)"><i class="fa-regular fa-clock" style="margin-right:3px"></i><?= e($eta) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <strong class="mono" style="color:var(--text)"><?= tk($o['total_price'] ?? 0) ?></strong>
              <?php if ($disc > 0): ?>
                <div style="font-size:10.5px;color:var(--green-tx);font-weight:600">&minus; <?= tk($disc) ?> saved</div>
              <?php endif; ?>
            </td>
            <td>
              <div style="font-size:11px;color:var(--muted);margin-bottom:3px"><?= e($o['payment_method'] ?? 'COD') ?></div>
              <span class="pay-badge-slot"><?= status_badge($payVal) ?></span>
            </td>
            <td class="col-status"><?= status_badge($stVal) ?></td>
            <td class="col-action" style="text-align:right;padding-right:16px">
              <?= admin_order_action_buttons($oid, $stVal) ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <div class="fo-table-foot">
      <div>
        <span>Showing <?= count($orders) ?> of <?= $allCount ?> orders</span>
        <span class="fo-dot-sep"></span>
        <span><span data-foot="active"><?= $actCount ?></span> active</span>
        <span class="fo-dot-sep"></span>
        <span><span data-foot="delivered"><?= $counts['delivered'] ?></span> delivered</span>
        <span class="fo-dot-sep"></span>
        <span><span data-foot="cancelled"><?= $counts['cancelled'] ?></span> cancelled</span>
      </div>
      <?php if ($status !== 'All' || $q !== ''): ?>
        <a href="orders.php" style="color:var(--accent);font-weight:600">Reset filters</a>
      <?php endif; ?>
    </div>
  </div>
</form>

<script>
(function(){
  var chkAll    = document.getElementById('chkAll');
  var bulkBar   = document.getElementById('bulkBar');
  var bulkCount = document.getElementById('bulkCount');
  var bulkLabel = document.getElementById('bulkLabel');
  var bulkClear = document.getElementById('bulkClear');
  var tbody     = document.querySelector('#ordersTable tbody');

  function getRowCbs(){ return [].slice.call(document.querySelectorAll('.row-cb')); }

  function syncBulk(){
    var cbs = getRowCbs();
    var checked = cbs.filter(function(cb){ return cb.checked; });
    cbs.forEach(function(cb){
      var tr = cb.closest('tr');
      if (tr) tr.classList.toggle('sel', cb.checked);
    });
    if (bulkBar) bulkBar.classList.toggle('show', checked.length > 0);
    if (bulkCount) bulkCount.textContent = checked.length;
    if (bulkLabel) bulkLabel.textContent = checked.length + (checked.length === 1 ? ' order selected' : ' orders selected');
    if (chkAll) {
      chkAll.checked = cbs.length > 0 && checked.length === cbs.length;
      chkAll.indeterminate = checked.length > 0 && checked.length < cbs.length;
    }
  }

  if (chkAll) {
    chkAll.addEventListener('change', function(){
      getRowCbs().forEach(function(cb){ cb.checked = chkAll.checked; });
      syncBulk();
    });
  }
  if (tbody) {
    tbody.addEventListener('click', function(ev){
      if (ev.target.closest('a, button')) return;
      var cb = ev.target.closest('.row-cb');
      if (cb) { syncBulk(); return; }
      var tr = ev.target.closest('tr.ord-row');
      if (!tr) return;
      var rcb = tr.querySelector('.row-cb');
      if (rcb) { rcb.checked = !rcb.checked; syncBulk(); }
    });
  }
  if (bulkClear) {
    bulkClear.addEventListener('click', function(){
      getRowCbs().forEach(function(cb){ cb.checked = false; });
      syncBulk();
    });
  }

  // Client-side column sort
  var curField = '', curAsc = true;
  [].slice.call(document.querySelectorAll('#ordersTable th.sortable')).forEach(function(th){
    th.addEventListener('click', function(){
      var field = th.dataset.sort;
      if (curField === field) curAsc = !curAsc; else { curField = field; curAsc = true; }
      [].slice.call(document.querySelectorAll('#ordersTable th.sortable')).forEach(function(x){ x.classList.remove('sorted'); });
      th.classList.add('sorted');

      var rows = [].slice.call(tbody.querySelectorAll('tr.ord-row'));
      var numeric = (field === 'id' || field === 'total');
      rows.sort(function(a, b){
        var va = a.dataset[field] || '', vb = b.dataset[field] || '';
        if (numeric) return curAsc ? (parseFloat(va) - parseFloat(vb)) : (parseFloat(vb) - parseFloat(va));
        return curAsc ? va.localeCompare(vb) : vb.localeCompare(va);
      });
      rows.forEach(function(r){ tbody.appendChild(r); });
    });
  });
})();
</script>
<?php admin_foot();