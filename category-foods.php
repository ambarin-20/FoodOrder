<?php
require 'includes/db_connect.php';
require 'includes/header.php';

$cat_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
$stmt->execute([$cat_id]);
$cat = $stmt->fetch();

if (!$cat) {
    echo "<div class='container' style='padding:40px'>Category not found.</div>";
    require 'includes/footer.php';
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM foods WHERE category_id = ? AND active='Yes'");
$stmt->execute([$cat_id]);
?>
<div class="container" style="padding:40px 0;">
    <h2>Foods in <?=htmlspecialchars($cat['title'])?></h2>
    <div class="grid-2">
    <?php while($food = $stmt->fetch()): ?>
        <div class="food-menu-box">
            <form action="">
                <div class="food-menu-img">
                    <img src="img/food/<?=htmlspecialchars($food['image'])?>" alt="" class="img-responsive img-curve">
                </div>
                <div class="food-menu-desc">
                    <h4><?=htmlspecialchars($food['title'])?></h4>
                    <p class="food-price">$<?=number_format($food['price'],2)?></p>
                    <p class="food-details"><?=htmlspecialchars($food['description'])?></p>
                    <input type="number" name="quantity" value="1" min="1">
                    <button class="btn-primary add-to-cart" data-food-id="<?= $food['id'] ?>">Add To Cart</button>
                </div>
            </form>
        </div>
    <?php endwhile; ?>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
