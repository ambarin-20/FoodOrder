<?php
// includes/header.php
if (session_status() == PHP_SESSION_NONE) session_start();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Online Food Delivery</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- CSS -->
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/font-awesome/css/font-awesome.css">
    <link rel="stylesheet" href="css/hover-min.css">
    <!-- JQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.js"></script>
</head>
<body>
<header class="navbar">
    <nav id="site-top-nav" class="navbar-menu navbar-fixed-top">
        <div class="container">
            <div class="logo">
                <a href="index.php" title="Logo">
                    <img src="img/logo.png" alt="Logo" class="img-responsive">
                </a>
            </div>
            <div class="menu text-right">
                <ul>
                    <li><a class="hvr-underline-from-center" href="index.php">Home</a></li>
                    <li><a class="hvr-underline-from-center" href="category-foods.php">Categories</a></li>
                    <li><a class="hvr-underline-from-center" href="foods.php">Foods</a></li>
                    <li><a class="hvr-underline-from-center" href="cart.php">Order</a></li>
                    <li><a class="hvr-underline-from-center" href="contact.php">Contact</a></li>

                    <?php if(isset($_SESSION['user_id'])): ?>
                        <li><a class="hvr-underline-from-center" href="#"><?=htmlspecialchars($_SESSION['full_name'])?></a></li>
                        <li><a class="hvr-underline-from-center" href="logout.php">Logout</a></li>
                    <?php else: ?>
                        <li><a class="hvr-underline-from-center" href="login.php">Login</a></li>
                        <li><a class="hvr-underline-from-center" href="register.php">Register</a></li>
                    <?php endif; ?>

                    <li>
                        <a id="shopping-cart" class="shopping-cart" href="cart.php">
                            <i class="fa fa-cart-arrow-down"></i>
                            <span class="badge" id="cart-count">
                                <?php
                                    // show cart count from session
                                    echo isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
                                ?>
                            </span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
</header>

<!-- Login Alert Popup (hidden by default) -->
<div id="login-alert" class="login-alert" style="display:none;">
    <div class="login-alert-box">
        <h2>Please Login First</h2>
        <p>You must be logged in to add items to your cart.</p>
        <button id="go-login" class="btn-primary">Login Now</button>
    </div>
</div>

<style>
/* minimal popup style - you can move to css/style.css */
.login-alert { position: fixed; top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.6);display:flex;justify-content:center;align-items:center;z-index:9999; }
.login-alert-box { background:#fff;padding:26px;border-radius:10px;text-align:center; width:320px; animation: scaleUp .25s ease; }
@keyframes scaleUp { from { transform: scale(.8); opacity:0 } to { transform: scale(1); opacity:1 } }
</style>

<script>
$(document).ready(function(){
    // when login button in popup clicked
    $('#go-login').click(function(){ window.location.href = 'login.php'; });

    // handle add to cart buttons: any element with class add-to-cart will be handled
    $('.add-to-cart').click(function(e){
        e.preventDefault();
        <?php if(!isset($_SESSION['user_id'])): ?>
            // show login popup
            $('#login-alert').fadeIn(180);
        <?php else: ?>
            // If user logged in, submit a hidden form or redirect to add_to_cart with params
            const foodId = $(this).data('food-id');
            const qty = $(this).closest('form').find('input[name="quantity"]').val() || 1;
            // redirect to add_to_cart.php
            window.location.href = 'add_to_cart.php?food_id=' + encodeURIComponent(foodId) + '&qty=' + encodeURIComponent(qty);
        <?php endif; ?>
    });

    // close popup when clicking outside box
    $('#login-alert').click(function(e){
        if(e.target === this) $(this).fadeOut(150);
    });
});
</script>
