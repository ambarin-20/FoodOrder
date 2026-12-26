<?php
require __DIR__ . '/admin_lib.php';
require_admin();

$hasPhone = admin_has_col($pdo, 'users', 'phone');
$hasEV    = admin_has_col($pdo, 'users', 'email_verified');
$hasPV    = admin_has_col($pdo, 'users', 'phone_verified');

$users = $pdo->query("
    SELECT u.id, u.full_name, u.email, u.user_type, u.created_at"
    . ($hasPhone ? ', u.phone' : ", '' AS phone")
    . ($hasEV ? ', u.email_verified' : ', 0 AS email_verified')
    . ($hasPV ? ', u.phone_verified' : ', 0 AS phone_verified')
    . ", COUNT(o.id) AS order_count, COALESCE(SUM(o.total_price), 0) AS spent
    FROM users u
    LEFT JOIN orders o ON o.user_id = u.id
    GROUP BY u.id
    ORDER BY u.id DESC
")->fetchAll();

admin_head('Customers', 'customers'); ?>

<div class="fo-head-row">
  <div>
    <h1 class="fo-title">Customers</h1>
    <p class="fo-sub">All registered accounts, verification status, and lifetime spending.</p>
  </div>
</div>

<section class="fo-controls">
  <div class="fo-segbar" id="custTabs">
    <button type="button" class="on" data-role="all">All <span class="fo-seg-cnt"><?= count($users) ?></span></button>
    <button type="button" data-role="customer">Customers</button>
    <button type="button" data-role="admin">Admins</button>
  </div>
  <div class="fo-search">
    <i class="fa-solid fa-magnifying-glass"></i>
    <input type="text" id="custSearch" placeholder="Search name, email, phone...">
  </div>
</section>

<div class="fo-panel">
  <div class="fo-table-wrap">
    <table class="fo-table" id="custTable">
      <thead>
        <tr>
          <th>User</th>
          <th>Phone</th>
          <th>Role</th>
          <th>Verified</th>
          <th>Orders</th>
          <th style="text-align:right">Total Spent</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($users as $u):
        $role = strtolower(trim((string)($u['user_type'] ?? 'customer')));
        $hay  = strtolower(($u['full_name'] ?? '') . ' ' . ($u['email'] ?? '') . ' ' . ($u['phone'] ?? ''));
      ?>
        <tr data-role="<?= e($role) ?>" data-text="<?= e($hay) ?>">
          <td>
            <strong style="color:var(--text)"><?= e($u['full_name'] ?? '') ?></strong>
            <div style="font-size:11.5px;color:var(--muted)"><?= e($u['email'] ?? '') ?></div>
          </td>
          <td class="mono"><?= e(!empty($u['phone']) ? $u['phone'] : '—') ?></td>
          <td>
            <span class="fo-pill <?= $role === 'admin' ? 'st-transit' : 'st-gray' ?>">
              <?= $role === 'admin' ? '<i class="fa-solid fa-user-shield"></i> Admin' : 'Customer' ?>
            </span>
          </td>
          <td>
            <?php if ($u['email_verified'] || $u['phone_verified']): ?>
              <span class="fo-pill st-done"><i class="fa-solid fa-check"></i> Verified</span>
            <?php else: ?>
              <span class="fo-pill st-warn">Pending</span>
            <?php endif; ?>
          </td>
          <td><?= (int)$u['order_count'] ?></td>
          <td class="mono" style="text-align:right;font-weight:600;color:var(--text)"><?= tk($u['spent']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(function(){
  var role = 'all', qEl = document.getElementById('custSearch');
  var rows = [].slice.call(document.querySelectorAll('#custTable tbody tr'));
  function apply(){
    var q = (qEl.value || '').trim().toLowerCase();
    rows.forEach(function(tr){
      var okR = (role === 'all') || (tr.dataset.role === role);
      var okQ = !q || tr.dataset.text.indexOf(q) !== -1;
      tr.style.display = (okR && okQ) ? '' : 'none';
    });
  }
  [].slice.call(document.querySelectorAll('#custTabs button')).forEach(function(b){
    b.addEventListener('click', function(){
      [].slice.call(document.querySelectorAll('#custTabs button')).forEach(function(x){ x.classList.remove('on'); });
      b.classList.add('on'); role = b.dataset.role; apply();
    });
  });
  if (qEl) qEl.addEventListener('input', apply);
})();
</script>
<?php admin_foot();