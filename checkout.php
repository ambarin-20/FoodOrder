<?php
require 'checkout_lib.php';
require_login();

$cart = cart_summary($pdo);
if (!$cart['items']) { header('Location: cart.php'); exit; }

/**
 * track_lib.php require না করেই ফাইল থেকে fo_delivery_areas() পড়ে নেয়,
 * যাতে otp_lib.php ডাবল-লোড হয়ে "Cannot redeclare" এরর না আসে।
 */
function fo_checkout_load_areas(): array {
    $areas = [];
    $trackFile = __DIR__ . '/track_lib.php';
    if (is_file($trackFile)) {
        $src = @file_get_contents($trackFile);
        if ($src !== false && preg_match('/function\s+fo_delivery_areas\s*\([^)]*\)[^{]*\{(.*?)\}/s', $src, $fnMatch)) {
            $body = $fnMatch[1];
            if (preg_match_all('/[\'"]([^\'"\r\n]+)[\'"]\s*=>\s*\[\s*[\'"]min[\'"]\s*=>\s*(\d+)\s*,\s*[\'"]max[\'"]\s*=>\s*(\d+)/', $body, $rows, PREG_SET_ORDER)) {
                foreach ($rows as $r) {
                    $areas[$r[1]] = ['min' => (int)$r[2], 'max' => (int)$r[3]];
                }
            }
        }
    }

    if (!$areas) {
        $areas = [
            'Old Dhaka (Wari / Gandaria)' => ['min' => 25, 'max' => 40],
            'Other Dhaka Area'            => ['min' => 40, 'max' => 60],
        ];
    }

    $extras = [
        'Savar'       => ['min' => 60, 'max' => 85],
        'Narayanganj' => ['min' => 60, 'max' => 85],
    ];
    $missing = [];
    foreach ($extras as $name => $range) {
        if (!isset($areas[$name])) {
            $missing[$name] = $range;
        }
    }
    if ($missing) {
        $ordered  = [];
        $inserted = false;
        foreach ($areas as $name => $range) {
            if ($name === 'Other Dhaka Area' && !$inserted) {
                foreach ($missing as $mName => $mRange) {
                    $ordered[$mName] = $mRange;
                }
                $inserted = true;
            }
            $ordered[$name] = $range;
        }
        if (!$inserted) {
            foreach ($missing as $mName => $mRange) {
                $ordered[$mName] = $mRange;
            }
        }
        $areas = $ordered;
    }

    return $areas;
}

$user_id = (int)$_SESSION['user_id'];
$errors  = [];
$areas   = fo_checkout_load_areas();

// prefill email and phone from the users table
$u = $pdo->prepare("SELECT email, phone FROM users WHERE id = ?");
$u->execute([$user_id]);
$ud = $u->fetch() ?: [];

$form = [
    'full_name'     => $_SESSION['full_name'] ?? '',
    'phone'         => $ud['phone'] ?? '',
    'email'         => $ud['email'] ?? '',
    'delivery_area' => '',
    'address'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['full_name', 'phone', 'email', 'delivery_area', 'address'] as $k) {
        $form[$k] = trim($_POST[$k] ?? '');
    }

    if ($form['full_name'] === '' || strlen($form['full_name']) > 100) $errors[] = 'Please enter your full name (up to 100 characters).';
    if (strlen($form['email']) > 150) $errors[] = 'Email address is too long.';
    if (strlen($form['address']) > 500) $errors[] = 'Address is too long (500 characters maximum).';
    if (!preg_match('/^01[3-9][0-9]{8}$/', $form['phone'])) $errors[] = 'Enter a valid 11-digit Bangladeshi mobile number (e.g. 01712345678).';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if ($form['delivery_area'] === '' || !isset($areas[$form['delivery_area']])) $errors[] = 'Please select your delivery location.';
    $addrLen = function_exists('mb_strlen') ? mb_strlen($form['address']) : strlen($form['address']);
    if ($addrLen < 8) $errors[] = 'Please enter your full delivery address.';

    if (!$errors) {
        rate_limit('order', (string)$user_id, 10, 3600);
        $tran_id = 'FO' . date('ymdHis') . random_int(100, 999);

        // orders টেবিলের কলাম ও টাইপ চেক
        $orderColTypes = [];
        try {
            foreach ($pdo->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_ASSOC) as $colRow) {
                $orderColTypes[$colRow['Field']] = strtolower((string)($colRow['Type'] ?? ''));
            }
        } catch (Throwable $ex) {}

        $cols = ['user_id', 'full_name', 'phone', 'email', 'address', 'total_price', 'status', 'payment_method', 'payment_status', 'tran_id'];
        $vals = [$user_id, $form['full_name'], $form['phone'], $form['email'], $form['address'], $cart['total'], 'Pending', 'COD', 'Unpaid', $tran_id];

        if (isset($orderColTypes['delivery_area'])) {
            $cols[] = 'delivery_area';
            $vals[] = $form['delivery_area'];
        }
        if (isset($orderColTypes['eta_minutes'])) {
            $etaInfo = $areas[$form['delivery_area']];
            $etaMin  = (int)($etaInfo['min'] ?? 40);
            $etaMax  = (int)($etaInfo['max'] ?? 60);
            $cols[]  = 'eta_minutes';
            if (strpos($orderColTypes['eta_minutes'], 'int') !== false) {
                $vals[] = (int)round(($etaMin + $etaMax) / 2);
            } else {
                $vals[] = $etaMin . '-' . $etaMax . ' min';
            }
        }

        $placeholders = implode(',', array_fill(0, count($cols), '?'));

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare("INSERT INTO orders (" . implode(', ', $cols) . ") VALUES ($placeholders)");
            $ins->execute($vals);
            $order_id = (int)$pdo->lastInsertId();

            $item = $pdo->prepare("INSERT INTO order_items (order_id, food_id, price, quantity, total) VALUES (?,?,?,?,?)");
            foreach ($cart['items'] as $it) {
                $item->execute([$order_id, $it['id'], $it['price'], $it['qty'], $it['line']]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log((string)$ex);
            stop_request(500, 'Could not save your order. Please try again.');
        }

        unset($_SESSION['cart'], $_SESSION['cart_map']);
        header('Location: order_success.php?id=' . $order_id);
        exit;
    }
}

$selectedEta = '';
if ($form['delivery_area'] !== '' && isset($areas[$form['delivery_area']])) {
    $selInfo     = $areas[$form['delivery_area']];
    $selectedEta = (int)($selInfo['min'] ?? 40) . '-' . (int)($selInfo['max'] ?? 60) . ' min';
}

page_head('Checkout'); ?>
<style>
  select#deliveryArea {
    width: 100%;
    padding: 11px 13px;
    border: 1.5px solid #e1e1e1;
    border-radius: 10px;
    font-size: 15px;
    font-family: inherit;
    background: #fff;
    outline: none;
  }
  select#deliveryArea:focus {
    border-color: #ff6a00;
    box-shadow: 0 0 0 4px rgba(255, 106, 0, .12);
  }
  .eta-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 8px;
    padding: 6px 11px;
    border-radius: 999px;
    background: #fff4ec;
    border: 1px solid #ffd2b3;
    color: #c2410c;
    font-size: 13px;
    font-weight: 600;
  }
</style>

<h1>Checkout</h1>

<form method="POST" class="grid">
  <?= csrf_field() ?>
  <div class="card">
    <h3><i class="fa-solid fa-truck"></i> Delivery details</h3>

    <?php foreach ($errors as $er): ?><div class="err"><?= e($er) ?></div><?php endforeach; ?>

    <label>Full name</label>
    <input type="text" name="full_name" value="<?= e($form['full_name']) ?>" required>
    <label>Mobile number</label>
    <input type="text" name="phone" placeholder="01XXXXXXXXX" value="<?= e($form['phone']) ?>" required>
    <label>Email</label>
    <input type="email" name="email" value="<?= e($form['email']) ?>" required>

    <label for="deliveryArea">Delivery location</label>
    <select id="deliveryArea" name="delivery_area" required>
      <option value="">-- Select your delivery area --</option>
      <?php foreach ($areas as $areaName => $info):
        $min = (int)($info['min'] ?? 40);
        $max = (int)($info['max'] ?? 60);
        $etaLabel = $min . '-' . $max . ' min';
      ?>
        <option value="<?= e($areaName) ?>"
                data-eta="<?= e($etaLabel) ?>"
                <?= ($form['delivery_area'] === $areaName) ? 'selected' : '' ?>>
          <?= e($areaName) ?> (<?= e($etaLabel) ?>)
        </option>
      <?php endforeach; ?>
    </select>
    <div id="etaHint" class="eta-pill" style="<?= $selectedEta ? '' : 'display:none;' ?>">
      <i class="fa-regular fa-clock"></i>
      Estimated arrival: <span id="etaHintText"><?= e($selectedEta) ?></span>
    </div>

    <label style="margin-top:14px">Delivery address</label>
    <textarea name="address" placeholder="House, road, block/landmark (e.g. Savar Bus Stand or Chashara, Narayanganj)" required><?= e($form['address']) ?></textarea>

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

<script>
(function () {
  var sel  = document.getElementById('deliveryArea');
  var pill = document.getElementById('etaHint');
  var text = document.getElementById('etaHintText');
  if (!sel || !pill || !text) return;

  function updateEta() {
    var opt = sel.options[sel.selectedIndex];
    var eta = opt ? (opt.getAttribute('data-eta') || '') : '';
    if (eta) {
      text.textContent = eta;
      pill.style.display = 'inline-flex';
    } else {
      pill.style.display = 'none';
    }
  }
  sel.addEventListener('change', updateEta);
  updateEta();
})();
</script>
<?php page_foot();