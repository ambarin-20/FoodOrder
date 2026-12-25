<?php
session_start();

$conn = mysqli_connect("localhost", "root", "", "my_database");
if (!$conn) {
    die("DB Connection Failed: " . mysqli_connect_error());
}

$sql = "SELECT * FROM payment_history ORDER BY id DESC";
$result = mysqli_query($conn, $sql);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Payment History</title>
    <style>
        body{
            font-family: Poppins, sans-serif;
            background:#f2f2f2;
            padding:30px;
        }
        h2{ text-align:center; margin-bottom:20px; }
        table{
            width:80%;
            margin:auto;
            border-collapse:collapse;
            background:white;
            box-shadow:0 4px 15px rgba(0,0,0,0.1);
        }
        th, td{
            padding:12px;
            border:1px solid #ddd;
            text-align:center;
        }
        th{ background:#007bff; color:white; }
        tr:nth-child(even){ background:#f9f9f9; }
        .back-btn{
            display:block;
            width:200px;
            margin:25px auto;
            text-align:center;
            padding:12px;
            background:#28a745;
            color:white;
            text-decoration:none;
            border-radius:8px;
        }
        .home-btn{
            display:block;
            width:200px;
            margin:10px auto;
            text-align:center;
            padding:12px;
            background:#ff6600;
            color:white;
            text-decoration:none;
            border-radius:8px;
        }
    </style>
</head>
<body>

<h2>Payment History</h2>

<table>
    <tr>
        <th>ID</th>
        <th>Method</th>
        <th>Number</th>
        <th>Amount</th>
        <th>Date</th>
    </tr>

    <?php while($row = mysqli_fetch_assoc($result)): ?>
        <tr>
            <td><?= $row['id'] ?></td>
            <td><?= $row['method'] ?></td>
            <td><?= $row['number'] ?></td>
            <td><?= $row['amount'] ?> BDT</td>
            <td><?= $row['created_at'] ?></td>
        </tr>
    <?php endwhile; ?>
</table>

<a class="back-btn" href="payment.php">⬅ Back to Payment</a>
<a class="home-btn" href="index.php">🏠 Back to Home</a>

</body>
</html>
