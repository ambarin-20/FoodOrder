<?php
session_start();

// Database connection
$conn = mysqli_connect("localhost", "root", "", "my_database");
if (!$conn) die("DB Error: " . mysqli_connect_error());

// If cart empty
if (!isset($_SESSION['cart']) || count($_SESSION['cart']) == 0) {
    die("Cart is empty!");
}

// Calculate total
$total = 0;
foreach ($_SESSION['cart'] as $item) {
    $total += $item['price'];
}

// Get payment data
$method = $_GET['method'] ?? "unknown";
$phone  = $_GET['phone'] ?? "none";

// Insert into DB
$sql = "INSERT INTO payments(method, phone, amount) VALUES('$method', '$phone', '$total')";
mysqli_query($conn, $sql);

// Clear cart after success
$_SESSION['cart'] = [];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Payment Successful</title>
    <style>
        body{
            font-family:Poppins, sans-serif;
            text-align:center;
            padding-top:80px;
            background:#f1fff1;
        }
        .box{
            width:50%;
            margin:auto;
            background:white;
            padding:30px;
            border-radius:15px;
            box-shadow:0 4px 15px rgba(0,0,0,0.1);
        }
        .btn{
            display:inline-block;
            text-decoration:none;
            padding:12px 20px;
            background:#28a745;
            color:white;
            border-radius:8px;
            margin-top:20px;
        }
    </style>
</head>
<body>

<div class="box">
    <h1 style="color:green;">Payment Successful!</h1>
    <p>Method: <b><?= ucfirst($method) ?></b></p>
    <p>Amount Paid: <b>৳ <?= $total ?></b></p>

    <a class="btn" href="index.php">Back to Home</a>
    <br><br>
    <a class="btn" style="background:#007bff;" href="payment-history.php">View Payment History</a>
</div>

</body>
</html>
