<?php
require 'includes/db_connect.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$food_id = isset($_GET['food_id']) ? (int)$_GET['food_id'] : 0;
$qty = isset($_GET['qty']) ? max(1,(int)$_GET['qty']) : 1;

if ($food_id <= 0) {
    header("Location: index.php");
    exit;
}

// fetch food
$stmt = $pdo->prepare("SELECT id, title, price, image FROM foods WHERE id = ? AND active='Yes' LIMIT 1");
$stmt->execute([$food_id]);
$food = $stmt->fetch();

if (!$food) {
    header("Location: index.php");
    exit;
}

// initialize cart in session
if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

// if already present, update quantity
$found = false;
foreach($_SESSION['cart'] as &$item){
    if ($item['food_id'] == $food['id']) { $item['quantity'] += $qty; $found = true; break; }
}
if (!$found) {
    $_SESSION['cart'][] = [
        'food_id' => $food['id'],
        'title' => $food['title'],
        'price' => $food['price'],
        'image' => $food['image'],
        'quantity' => $qty
    ];
}
header("Location: cart.php");
exit;
