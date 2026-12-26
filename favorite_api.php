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
    echo json_encode(['ok' => false, 'auth' => true, 'msg' => 'Please login first to save favourites.']);
    exit;
}

if (!site_has_table($pdo, 'favorites')) {
    echo json_encode(['ok' => false, 'msg' => 'Please run upgrade_v2.sql in phpMyAdmin first.']);
    exit;
}

$uid    = (int)$_SESSION['user_id'];
rate_limit('favorite', (string)$uid, 60, 60);
$foodId = (int)($_POST['id'] ?? 0);

$chk = $pdo->prepare("SELECT id FROM foods WHERE id = ? AND active = 'Yes' LIMIT 1");
$chk->execute([$foodId]);
if (!$chk->fetchColumn()) {
    echo json_encode(['ok' => false, 'msg' => 'Food item not found.']);
    exit;
}

$exists = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND food_id = ? LIMIT 1");
$exists->execute([$uid, $foodId]);

if ($exists->fetchColumn()) {
    $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND food_id = ?")->execute([$uid, $foodId]);
    $saved = false;
    $msg   = 'Removed from Favourites';
} else {
    $pdo->prepare("INSERT IGNORE INTO favorites (user_id, food_id) VALUES (?, ?)")->execute([$uid, $foodId]);
    $saved = true;
    $msg   = 'Saved to Favourites';
}

$cntSt = $pdo->prepare("
    SELECT COUNT(*)
    FROM favorites fav
    INNER JOIN foods f ON f.id = fav.food_id AND f.active = 'Yes'
    WHERE fav.user_id = ?
");
$cntSt->execute([$uid]);
$count = (int)$cntSt->fetchColumn();

echo json_encode(['ok' => true, 'saved' => $saved, 'count' => $count, 'msg' => $msg]);