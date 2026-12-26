<?php
require __DIR__ . '/admin_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'Method not allowed.']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'msg' => 'Session expired. Please log in again.']);
    exit;
}

$ust = $pdo->prepare("SELECT user_type FROM users WHERE id = ? LIMIT 1");
$ust->execute([(int)$_SESSION['user_id']]);
if (strtolower(trim((string)$ust->fetchColumn())) !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Admin access required.']);
    exit;
}

if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => 'Invalid security token. Please refresh the page.']);
    exit;
}

$id  = (int)($_POST['id'] ?? 0);
$new = trim((string)($_POST['status'] ?? ''));

if ($id <= 0 || !in_array($new, ORDER_STATUSES, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => 'Invalid order ID or status.']);
    exit;
}

try {
    $st = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $st->execute([$id]);
    $before = $st->fetch();

    if (!$before) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'msg' => 'Order not found.']);
        exit;
    }

    $prevStatus = trim((string)($before['status'] ?? 'Pending'));
    if ($prevStatus === '') $prevStatus = 'Pending';

    $changed = admin_update_order_status($pdo, $id, $new);

    $st->execute([$id]);
    $after = $st->fetch();

    $curStatus = trim((string)($after['status'] ?? $new));
    if ($curStatus === '') $curStatus = 'Pending';
    $payStatus = trim((string)($after['payment_status'] ?? 'Unpaid'));
    if ($payStatus === '') $payStatus = 'Unpaid';

    $counts = admin_order_counts($pdo);

    $revenue = 0.0;
    try {
        $revenue = (float)$pdo->query("SELECT COALESCE(SUM(total_price),0) FROM orders WHERE payment_status = 'Paid'")->fetchColumn();
    } catch (Throwable $ex) {
        $revenue = (float)$pdo->query("SELECT COALESCE(SUM(total_price),0) FROM orders WHERE status = 'Delivered'")->fetchColumn();
    }

    echo json_encode([
        'ok'                 => true,
        'changed'            => $changed,
        'id'                 => $id,
        'code'               => admin_order_code($id),
        'prev_status'        => $prevStatus,
        'status'             => $curStatus,
        'payment_status'     => $payStatus,
        'status_badge_html'  => status_badge($curStatus),
        'payment_badge_html' => status_badge($payStatus),
        'action_html'        => admin_order_action_buttons($id, $curStatus),
        'counts'             => $counts,
        'revenue_html'       => tk($revenue),
    ]);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'Could not update order status.']);
}