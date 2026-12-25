<?php
require 'checkout_lib.php';
require_login();

$cart = cart_summary($pdo);
if (!$cart['items']) { header('Location: cart.php'); exit; }

$user_id = (int)$_SESSION['user_id'];
$errors  = [];

// prefill email and phone from the users table
$u = $pdo->prepare("SELECT email, phone FROM users WHERE id = ?");
$u->execute([$user_id]);
$ud = $u->fetch() ?: [];

$form = [
    'full_name' => $_SESSION['full_name'] ?? '',
    'phone'     => $ud['phone'] ?? '',
    'email'     => $ud['email'] ?? '',
    'address'   => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['full_name', 'phone', 'email', 'address'] as $k) $form[$k] = trim($_POST[$k] ?? '');

    if ($form['full_name'] === '') $errors[] = 'Please enter your full name.';
    if (!preg_match('/^01[3-9][0-9]{8}$/', $form['phone'])) $errors[] = 'Enter a valid 11-digit Bangladeshi mobile number (e.g. 01712345678).';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($form['address']) < 8) $errors[] = 'Please enter your full delivery address.';

    if (!$errors) {
        $tran_id = 'FO' . date('ymdHis') . random_int(100, 999);

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare("INSERT INTO orders
                (user_id, full_name, phone, email, address, total_price, status, payment_method, payment_status, tran_id)
                VALUES (?,?,?,?,?,?, 'Pending', 'COD', 'Unpaid', ?)");
            $ins->execute([$user_id, $form['full_name'], $form['phone'], $form['email'],
                           $form['address'], $cart['total'], $tran_id]);
            $order_id = (int)$pdo->lastInsertId();

            $item = $pdo->prepare("INSERT INTO order_items (order_id, food_id, price, quantity, total) VALUES (?,?,?,?,?)");
            foreach ($cart['items'] as $it) {
                $item->execute([$order_id, $it['id'], $it['price'], $it['qty'], $it['line']]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            die('Could not save your order: ' . e($ex->getMessage()));
        }

        unset($_SESSION['cart']);
        header('Location: order_success.php?id=' . $order_id);
        exit;
    }
}

page_head('Checkout'); ?>
<h1>Checkout</h1>

<form method="POST" class="grid">
  <div class="card">
    <h3><i class="fa-solid fa-truck"></i> Delivery details</h3>

    <?php foreach ($errors as $er): ?><div class="err"><?= e($er) ?></div><?php endforeach; ?>

    <label>Full name</label>
    <input type="text" name="full_name" value="<?= e($form['full_name']) ?>" required>
    <label>Mobile number</label>
    <input type="text" name="phone" placeholder="01XXXXXXXXX" value="<?= e($form['phone']) ?>" required>
    <label>Email</label>
    <input type="email" name="email" value="<?= e($form['email']) ?>" required>
    <label>Delivery address</label>
    <textarea name="address" required><?= e($form['address']) ?></textarea>

    <h3 style="margin-top:26px"><i class="fa-solid fa-wallet"></i> Payment method</h3>
    <div class="method sel">
      <i class="fa-solid fa-circle-check" style="color:#ff6a00;margin-top:3px"></i>
      <span><b>Cash on Delivery</b><small>Pay in cash when your food arrives.</small></span>
    </div>

    <button class="btn full" type="submit">Place Order</button>
  </div>

  <div class="card">
    <h3><i class="fa-solid fa-receipt"></i> Order summary</h3>
    <?php foreach ($cart['items'] as $it): ?>
      <div class="sum-row">
        <div class="sum-item">
          <img src="img/food/<?= e($it['image']) ?>" alt="">
          <div><b><?= e($it['title']) ?></b><br><small><?= (int)$it['qty'] ?> &times; <?= money($it['price']) ?></small></div>
        </div>
        <div><?= money($it['line']) ?></div>
      </div>
    <?php endforeach; ?>
    <div class="total"><span>Total</span><span><?= money($cart['total']) ?></span></div>
    <p style="font-size:12px;color:#999;margin:12px 0 0">Prices are checked again on the server when you place the order.</p>
    <a href="cart.php" class="btn ghost" style="margin-top:14px">&larr; Edit cart</a>
  </div>
</form>
<?php page_foot();