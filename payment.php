<?php
session_start();

/* ===================== DB CONNECTION ===================== */
$conn = mysqli_connect("localhost", "root", "", "my_database");
if (!$conn) {
    die("DB Connection Failed: " . mysqli_connect_error());
}

/* ===================== PAYMENT SUCCESS ===================== */
if (isset($_POST['confirm_payment'])) {

    $method = $_POST['method'];
    $number = $_POST['number'];
    $amount = $_POST['amount'];

    $sql = "INSERT INTO payment_history (user_id, method, number, amount) 
            VALUES ('1', '$method', '$number', '$amount')";
    mysqli_query($conn, $sql);

    // Redirect to payment history
    header("Location: payment-history.php");
    exit();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Payment Page</title>
    <style>
        body{
            font-family: Poppins, sans-serif;
            background:#f9f9f9;
            text-align:center;
            padding-top:80px;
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
            background:#28a745;
            color:white;
            padding:12px 20px;
            text-decoration:none;
            display:inline-block;
            border-radius:8px;
            margin:10px;
            font-size:18px;
            cursor:pointer;
        }
        .btn:hover{ opacity:0.9; }

        /* POPUP */
        .popup{
            display:none;
            position:fixed;
            left:0; top:0;
            width:100%; height:100%;
            background:rgba(0,0,0,0.6);
        }
        .popup-box{
            background:white;
            width:35%;
            margin:120px auto;
            padding:25px;
            border-radius:15px;
            text-align:center;
        }
        input{
            width:80%;
            padding:10px;
            margin-top:10px;
            border-radius:8px;
            border:1px solid #ccc;
            font-size:16px;
        }
        .next-btn{
            background:#007bff;
            color:white;
            padding:10px 20px;
            border:none;
            margin-top:15px;
            border-radius:8px;
            cursor:pointer;
            font-size:16px;
        }
        .next-btn:hover{ opacity:0.9; }
    </style>

<script>
function openPayment(method){
    document.getElementById("payment_method").value = method;
    document.getElementById("popup-number").style.display = "block";
}

function goPin(){
    let num = document.getElementById("number").value;

    if(num.length != 11){
        alert("Enter valid 11 digit number");
        return;
    }

    document.getElementById("popup-number").style.display = "none";
    document.getElementById("popup-pin").style.display = "block";
}

function goOtp(){
    let pin = document.getElementById("pin").value;

    if(pin.length != 4){
        alert("Enter valid 4 digit PIN");
        return;
    }

    document.getElementById("popup-pin").style.display = "none";
    document.getElementById("popup-otp").style.display = "block";
}

function finalSubmit(){
    let otp = document.getElementById("otp").value;

    if(otp.length != 4){
        alert("Enter valid 4 digit OTP");
        return;
    }

    document.getElementById("hidden_number").value = 
        document.getElementById("number").value;

    document.getElementById("finalForm").submit();
}
</script>

</head>
<body>

<div class="box">
    <h2>Payment Options</h2>

    <button class="btn" onclick="openPayment('Bkash')">Bkash</button>
    <button class="btn" style="background:#ff6600;" onclick="openPayment('Nagad')">Nagad</button>
    <button class="btn" style="background:#007bff;" onclick="openPayment('Card')">Card</button>
</div>

<!-- POPUP 1: NUMBER -->
<div class="popup" id="popup-number">
    <div class="popup-box">
        <h3>Enter Phone Number</h3>
        <input type="text" id="number" placeholder="11 Digit Number">
        <button class="next-btn" onclick="goPin()">Next</button>
    </div>
</div>

<!-- POPUP 2: PIN -->
<div class="popup" id="popup-pin">
    <div class="popup-box">
        <h3>Enter PIN</h3>
        <input type="password" id="pin" placeholder="4 Digit PIN">
        <button class="next-btn" onclick="goOtp()">Next</button>
    </div>
</div>

<!-- POPUP 3: OTP -->
<div class="popup" id="popup-otp">
    <div class="popup-box">
        <h3>Enter OTP</h3>

        <form method="POST" id="finalForm">
            <input type="hidden" name="method" id="payment_method">
            <input type="hidden" name="number" id="hidden_number">
            <input type="hidden" name="amount" value="500">
            <input type="hidden" name="confirm_payment" value="1">

            <input type="text" id="otp" placeholder="4 Digit OTP">
        </form>

        <button class="next-btn" onclick="finalSubmit()">Confirm Payment</button>
    </div>
</div>

</body>
</html>
