<?php
require 'site_lib.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'POST only']);
    exit;
}

$act  = $_POST['action'] ?? '';
$id   = (int)($_POST['id'] ?? 0);
$qty  = (int)($_POST['qty'] ?? 1);
$cart = cart_get();

if ($act === 'add' || $act === 'set') {
    $st = $pdo->prepare("SELECT id FROM foods WHERE id = ? AND active = 'Yes'");
    $st->execute([$id]);
    if (!$st->fetchColumn()) {
        echo json_encode(['ok' => false, 'msg' => 'This item is not available.']);
        exit;
    }
}

switch ($act) {
    case 'add':
        $cart[$id] = min(20, ($cart[$id] ?? 0) + max(1, $qty));
        break;
    case 'set':
        if ($qty <= 0) unset($cart[$id]); else $cart[$id] = min(20, $qty);
        break;
    case 'remove':
        unset($cart[$id]);
        break;
    case 'clear':
        $cart = [];
        break;
    default:
        echo json_encode(['ok' => false, 'msg' => 'Unknown action']);
        exit;
}
cart_save($cart);

$d    = cart_details($pdo);
$line = 0;
foreach ($d['items'] as $it) {
    if ($it['id'] === $id) $line = $it['line'];
}
echo json_encode(['ok' => true, 'count' => $d['count'], 'total' => $d['total'], 'line' => $line, 'qty' => $cart[$id] ?? 0]);