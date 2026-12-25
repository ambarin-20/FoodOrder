<?php
require 'includes/db_connect.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
if (empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$full = $_POST['full_name'] ?? $_SESSION['full_name'] ?? '';
$phone = $_POST['phone'] ?? '';
$email = $_POST['email'] ?? '';
$address = $_POST['address'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_order'])) {
    // calculate total
    $total = 0;
    foreach($_SESSION['cart'] as $it) $total += $it['price'] * $it['quantity'];

    // insert order
    $stmt = $pdo->prepare("INSERT INTO orders (user_id, full_name, phone, email, address, total_price) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$user_id, $full, $phone, $email, $address, $total]);
    $order_id = $pdo->lastInsertId();

    // insert order items
    $stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, food_id, price, quantity, total) VALUES (?,?,?,?,?)");
    foreach($_SESSION['cart'] as $it) {
        $stmtItem->execute([$order_id, $it['food_id'], $it['price'], $it['quantity'], $it['price']*$it['quantity']]);
    }

    // clear cart
    unset($_SESSION['cart']);

    header("Location: order_success.php?id=".$order_id);
    exit;
}

require 'includes/header.php';
?>
<div class="container" style="padding:40px 0;">
    <h2>Place Order</h2>
    <p>Fill delivery details and confirm order.</p>
    <form method="post" action="">
        <label>Full name</label><br>
        <input type="text" name="full_name" value="<?=htmlspecialchars($_SESSION['full_name'] ?? '')?>" required><br><br>
        <label>Phone</label><br>
        <input type="text" name="phone" required><br><br>
        <label>Email</label><br>
        <input type="email" name="email" value="<?=htmlspecialchars($_SESSION['email'] ?? '')?>"><br><br>
        <label>Address</label><br>
        <textarea name="address" required></textarea><br><br>
        <button class="btn-primary" type="submit" name="confirm_order">Confirm Order</button>
    </form>
</div>
<?php require 'includes/footer.php'; ?>
