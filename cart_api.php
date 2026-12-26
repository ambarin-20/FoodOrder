<?php
require 'site_lib.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'POST only']);
    exit;
}

rate_limit('cart', client_ip(), 240, 60);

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

$d = cart_details($pdo);
$line = 0; $lineOrig = 0; $lineSavings = 0;
foreach ($d['items'] as $it) {
    if ((int)$it['id'] === $id) {
        $line        = $it['line'];
        $lineOrig    = $it['line_orig'];
        $lineSavings = $it['line_savings'];
    }
}

echo json_encode([
    'ok'            => true,
    'count'         => $d['count'],
    'subtotal_orig' => $d['subtotal_orig'],
    'savings'       => $d['savings'],
    'total'         => $d['total'],
    'line'          => $line,
    'line_orig'     => $lineOrig,
    'line_savings'  => $lineSavings,
    'qty'           => $cart[$id] ?? 0,
]);