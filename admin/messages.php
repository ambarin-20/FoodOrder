<?php
require __DIR__ . '/admin_lib.php';
require_admin();

$hasTbl = admin_has_table($pdo, 'contact_messages');

if ($hasTbl && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $mid = (int)($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM contact_messages WHERE id = ?")->execute([$mid]);
    $_SESSION['flash'] = 'Message deleted.';
    header('Location: messages.php');
    exit;
}

$msgs = $hasTbl ? $pdo->query("SELECT * FROM contact_messages ORDER BY id DESC LIMIT 200")->fetchAll() : [];
admin_head('Customer Messages', 'messages'); ?>

<div class="fo-head-row">
  <div>
    <h1 class="fo-title">Messages</h1>
    <p class="fo-sub">Inquiries sent through your storefront Contact page.</p>
  </div>
</div>

<div class="fo-panel">
  <div class="fo-table-wrap">
    <table class="fo-table">
      <thead>
        <tr>
          <th>From</th>
          <th>Subject &amp; Message</th>
          <th>Date</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$hasTbl): ?>
        <tr><td colspan="4" style="text-align:center;padding:34px;color:var(--muted)">Table <code>contact_messages</code> not found.</td></tr>
      <?php elseif (!$msgs): ?>
        <tr><td colspan="4" style="text-align:center;padding:34px;color:var(--muted)">No customer messages yet.</td></tr>
      <?php else: foreach ($msgs as $m): ?>
        <tr>
          <td>
            <strong style="color:var(--text)"><?= e($m['name'] ?? '') ?></strong>
            <div style="font-size:11.5px;color:var(--muted)"><?= e($m['email'] ?? '') ?></div>
          </td>
          <td style="max-width:420px">
            <strong style="color:var(--text);display:block"><?= e($m['subject'] ?? '') ?></strong>
            <span style="font-size:12px;color:var(--muted)"><?= e(mb_strimwidth((string)($m['message'] ?? ''), 0, 140, '…')) ?></span>
          </td>
          <td class="mono" style="font-size:11.5px;white-space:nowrap"><?= e(!empty($m['created_at']) ? date('d M Y, g:i A', strtotime($m['created_at'])) : '—') ?></td>
          <td style="text-align:right;white-space:nowrap">
            <a class="fo-btn ghost sm" href="mailto:<?= e($m['email'] ?? '') ?>?subject=Re:%20<?= rawurlencode((string)($m['subject'] ?? 'FoodOrder Support')) ?>"><i class="fa-solid fa-reply"></i> Reply</a>
            <form method="POST" style="display:inline;margin:0" onsubmit="return confirm('Delete this message?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="fo-btn danger sm"><i class="fa-solid fa-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php admin_foot();