<?php
require 'site_lib.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'POST only']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'msg' => 'Please login to submit a review.']);
    exit;
}

if (!site_has_table($pdo, 'food_reviews')) {
    echo json_encode(['ok' => false, 'msg' => 'Please run upgrade_v2.sql in phpMyAdmin first.']);
    exit;
}

$uid     = (int)$_SESSION['user_id'];
rate_limit('review', (string)$uid, 20, 600);
$orderId = (int)($_POST['order_id'] ?? 0);
$foodId  = (int)($_POST['food_id'] ?? 0);
$rating  = (int)($_POST['rating'] ?? 0);
$comment = trim((string)($_POST['comment'] ?? ''));

if ($orderId <= 0 || $foodId <= 0 || $rating < 1 || $rating > 5) {
    echo json_encode(['ok' => false, 'msg' => 'Please choose a star rating (1 to 5).']);
    exit;
}
if (strlen($comment) > 500) {
    $comment = substr($comment, 0, 500);
}

// Verify order belongs to user and is not cancelled
$ost = $pdo->prepare("SELECT id, status FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
$ost->execute([$orderId, $uid]);
$ord = $ost->fetch();
if (!$ord) {
    echo json_encode(['ok' => false, 'msg' => 'Order not found.']);
    exit;
}
if (($ord['status'] ?? '') === 'Cancelled') {
    echo json_encode(['ok' => false, 'msg' => 'Cancelled orders cannot be reviewed.']);
    exit;
}

// Verify food item was in this order
$ist = $pdo->prepare("SELECT id FROM order_items WHERE order_id = ? AND food_id = ? LIMIT 1");
$ist->execute([$orderId, $foodId]);
if (!$ist->fetchColumn()) {
    echo json_encode(['ok' => false, 'msg' => 'This food item is not part of this order.']);
    exit;
}

// Insert or update review
$ins = $pdo->prepare("
    INSERT INTO food_reviews (order_id, food_id, user_id, rating, comment, created_at)
    VALUES (?, ?, ?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = NOW()
");
$ins->execute([$orderId, $foodId, $uid, $rating, $comment]);

// Auto-update average rating in foods table so foods.php Rating filter stays accurate
$avgSt = $pdo->prepare("SELECT ROUND(AVG(rating), 1) AS avg_r, COUNT(*) AS cnt FROM food_reviews WHERE food_id = ?");
$avgSt->execute([$foodId]);
$stats = $avgSt->fetch();
$avgR  = (float)($stats['avg_r'] ?? $rating);
$cnt   = (int)($stats['cnt'] ?? 1);

if (site_has_col($pdo, 'foods', 'rating')) {
    $pdo->prepare("UPDATE foods SET rating = ? WHERE id = ?")->execute([$avgR, $foodId]);
}

echo json_encode([
    'ok'         => true,
    'rating'     => $rating,
    'comment'    => $comment,
    'avg_rating' => $avgR,
    'count'      => $cnt,
    'msg'        => 'Thanks! Your review has been saved.',
]);