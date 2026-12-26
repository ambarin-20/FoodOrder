<?php
require 'site_lib.php';

// 1. Safely detect optional columns/tables so this page never crashes
$foodCols = [];
foreach ($pdo->query("SHOW COLUMNS FROM foods")->fetchAll() as $col) {
    $foodCols[$col['Field']] = true;
}
$hasRating   = isset($foodCols['rating']);
$hasDiscount = isset($foodCols['discount_percent']);

$hasSold = false;
if ($pdo->query("SHOW TABLES LIKE 'order_items'")->fetchColumn()) {
    $oiCols = [];
    foreach ($pdo->query("SHOW COLUMNS FROM order_items")->fetchAll() as $col) {
        $oiCols[$col['Field']] = true;
    }
    $hasSold = isset($oiCols['food_id']) && isset($oiCols['quantity']);
}

// 2. Fetch active categories with first food image as thumbnail (no GROUP BY issue)
$cats = $pdo->query("
    SELECT c.id, c.title,
           (SELECT f2.image_name FROM foods f2
            WHERE f2.category_id = c.id AND f2.active = 'Yes'
              AND f2.image_name IS NOT NULL AND f2.image_name <> ''
            ORDER BY f2.id LIMIT 1) AS thumb
    FROM categories c
    WHERE c.active = 'Yes'
    ORDER BY c.id
")->fetchAll();

// 3. Fetch active foods with optional rating, discount & real order popularity
$selectExtra = '';
$selectExtra .= $hasRating   ? ', f.rating' : ', 0 AS rating';
$selectExtra .= $hasDiscount ? ', f.discount_percent' : ', 0 AS discount_percent';
$selectExtra .= $hasSold
    ? ', (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.food_id = f.id) AS sold'
    : ', 0 AS sold';

$foods = $pdo->query("
    SELECT f.id, f.title, f.description, f.price, f.image_name, f.category_id, c.title AS cat
           $selectExtra
    FROM foods f
    LEFT JOIN categories c ON c.id = f.category_id
    WHERE f.active = 'Yes'
    ORDER BY f.id
")->fetchAll();

// 4. Group foods by category (same structure as before so index.php #cat-X links still work)
$byCat = [];
foreach ($foods as $f) {
    $byCat[(int)$f['category_id']][] = $f;
}

$sections = [];
foreach ($cats as $c) {
    $cid = (int)$c['id'];
    if (!empty($byCat[$cid])) {
        $sections[] = [
            'id'    => $cid,
            'title' => $c['title'],
            'thumb' => $c['thumb'] ?? '',
            'foods' => $byCat[$cid],
        ];
        unset($byCat[$cid]);
    }
}
$others = [];
foreach ($byCat as $list) {
    foreach ($list as $f) $others[] = $f;
}
if ($others) {
    $sections[] = ['id' => 0, 'title' => 'More foods', 'thumb' => '', 'foods' => $others];
}

// Local food card renderer (adds filter data-attributes + optional rating/discount badges)
function fo_menu_card($f, $i, $hasRating, $hasDiscount) {
    $id       = (int)$f['id'];
    $price    = (float)$f['price'];
    $catId    = (int)$f['category_id'];
    $rating   = $hasRating ? (float)($f['rating'] ?? 0) : 0.0;
    $discount = $hasDiscount ? (int)($f['discount_percent'] ?? 0) : 0;
    $sold     = (int)($f['sold'] ?? 0);
    $hasPhoto = has_food_photo($f['image_name'] ?? '') ? 1 : 0;
    $text     = strtolower(($f['title'] ?? '') . ' ' . ($f['description'] ?? '') . ' ' . ($f['cat'] ?? ''));

    ob_start(); ?>
    <article class="food"
             data-id="<?= $id ?>"
             data-cat="<?= $catId ?>"
             data-price="<?= $price ?>"
             data-rating="<?= $rating ?>"
             data-discount="<?= $discount ?>"
             data-sold="<?= $sold ?>"
             data-photo="<?= $hasPhoto ?>"
             data-i="<?= (int)$i ?>"
             data-text="<?= e($text) ?>">
      <div class="pic">
        <?= food_img($f) ?>
        <?php if ($discount > 0): ?>
          <span class="fo-card-disc"><?= $discount ?>% OFF</span>
        <?php endif; ?>
        <?php if ($hasRating && $rating > 0): ?>
          <span class="fo-card-rate"><i class="fa-solid fa-star"></i> <?= number_format($rating, 1) ?></span>
        <?php endif; ?>
      </div>
      <div class="body">
        <?php if (!empty($f['cat'])): ?><span class="tag"><?= e($f['cat']) ?></span><?php endif; ?>
        <h3><?= e($f['title']) ?></h3>
        <div class="desc"><?= e($f['description'] ?? '') ?></div>
        <div class="row">
          <div class="price"><?= tk($price) ?></div>
          <div class="act-mini">
            <div class="qty">
              <button type="button" class="minus" aria-label="Less">&minus;</button>
              <span class="qv">1</span>
              <button type="button" class="plus" aria-label="More">+</button>
            </div>
            <button type="button" class="add"><i class="fa-solid fa-plus"></i> Add</button>
          </div>
        </div>
      </div>
    </article>
    <?php return ob_get_clean();
}

$q = trim($_GET['q'] ?? '');
site_head('Menu', 'menu'); ?>

<style>
  /* Card badges (makes sure .pic anchors badges cleanly) */
  .food .pic { position: relative; }
  .fo-card-disc, .fo-card-rate {
    position: absolute; top: 10px; z-index: 2;
    font-size: 11px; font-weight: 700; line-height: 1;
    padding: 5px 9px; border-radius: 999px;
    box-shadow: 0 4px 12px rgba(0,0,0,.18);
  }
  .fo-card-disc { left: 10px; background: var(--o2); color: #fff; }
  .fo-card-rate { right: 10px; background: rgba(255,255,255,.95); color: #222; display: inline-flex; align-items: center; gap: 4px; }
  .fo-card-rate i { color: #f59e0b; font-size: 10px; }

  /* Sticky Search + Quick Filter Chips bar */
  .fo-chips-row {
    display: flex; gap: 8px; overflow-x: auto; padding: 0 0 12px;
    scrollbar-width: none; align-items: center;
  }
  .fo-chips-row::-webkit-scrollbar { display: none; }
  .fo-fchip {
    flex: 0 0 auto; display: inline-flex; align-items: center; gap: 6px;
    padding: 8px 14px; border-radius: 999px;
    border: 1.5px solid #e4dbd3; background: #fff; color: var(--txt);
    font: inherit; font-size: 13px; font-weight: 500; cursor: pointer;
    white-space: nowrap; transition: .15s;
  }
  .fo-fchip:hover { border-color: var(--o); }
  .fo-fchip i.chev { font-size: 10px; color: #888; }
  .fo-fchip.active {
    background: #fff1e8; border-color: var(--o2); color: var(--o2); font-weight: 600;
  }
  .fo-fchip.active i.chev { color: var(--o2); }
  .fo-badge {
    min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px;
    background: var(--o2); color: #fff; font-size: 11px; font-weight: 700;
    display: inline-flex; align-items: center; justify-content: center;
  }
  .fo-badge:empty { display: none; }

  /* Quick reset + active filter summary strip */
  .fo-summary {
    display: none; align-items: center; flex-wrap: wrap; gap: 8px;
    padding: 14px 0 0; font-size: 13px; color: var(--mut);
  }
  .fo-summary.show { display: flex; }
  .fo-tag-pill {
    display: inline-flex; align-items: center; gap: 6px;
    background: #fff; border: 1px solid #e4dbd3; border-radius: 999px;
    padding: 5px 11px; font-size: 12px; color: var(--txt); font-weight: 500;
  }
  .fo-tag-pill button {
    border: 0; background: none; padding: 0; cursor: pointer;
    color: #999; font-size: 12px; line-height: 1;
  }
  .fo-tag-pill button:hover { color: var(--o2); }
  .fo-reset-link {
    border: 0; background: none; color: var(--o2); font: inherit;
    font-size: 12.5px; font-weight: 600; cursor: pointer; padding: 4px 6px;
    text-decoration: underline;
  }
  .fo-count-note { margin-left: auto; font-weight: 600; color: var(--txt); }

  /* Modal / Bottom sheet (above sticky navbar z-index:60) */
  body.fo-lock { overflow: hidden; }
  .fo-backdrop {
    position: fixed; inset: 0; z-index: 1000;
    background: rgba(10, 8, 6, .52);
    display: none; align-items: center; justify-content: center; padding: 20px;
  }
  .fo-backdrop.open { display: flex; }

  .fo-sheet {
    width: 100%; max-width: 680px; height: min(82vh, 660px);
    background: #fff; border-radius: 20px;
    display: flex; flex-direction: column; overflow: hidden;
    box-shadow: 0 24px 70px rgba(0,0,0,.32);
    animation: foPop .18s ease-out;
  }
  @keyframes foPop {
    from { opacity: 0; transform: translateY(16px) scale(.98); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
  }

  .fo-head {
    position: relative; text-align: center; flex-shrink: 0;
    padding: 16px 52px; border-bottom: 1px solid #eee7e0;
  }
  .fo-head h2 { margin: 0; font-size: 17px; font-weight: 700; color: var(--txt); }
  .fo-close {
    position: absolute; right: 14px; top: 50%; transform: translateY(-50%);
    width: 34px; height: 34px; border-radius: 50%; border: 0;
    background: #f4efe9; color: #333; cursor: pointer; font-size: 15px;
    display: flex; align-items: center; justify-content: center; transition: .15s;
  }
  .fo-close:hover { background: #e8dfd6; }

  .fo-body {
    flex: 1; min-height: 0;
    display: grid; grid-template-columns: 112px 1fr;
  }

  /* Left vertical tabs */
  .fo-nav {
    background: #faf7f4; border-right: 1px solid #eee7e0;
    overflow-y: auto; display: flex; flex-direction: column;
  }
  .fo-nav-btn {
    border: 0; background: transparent; padding: 16px 8px;
    display: flex; flex-direction: column; align-items: center; gap: 6px;
    font: inherit; font-size: 11.5px; color: #665e58; cursor: pointer;
    position: relative; text-align: center; transition: .15s;
  }
  .fo-nav-btn i { font-size: 16px; color: #8c827a; }
  .fo-nav-btn.active { background: #fff; color: var(--txt); font-weight: 600; }
  .fo-nav-btn.active i { color: var(--o2); }
  .fo-nav-btn.active::before {
    content: ""; position: absolute; left: 0; top: 8px; bottom: 8px;
    width: 4px; border-radius: 0 4px 4px 0; background: var(--o2);
  }

  /* Right ScrollSpy pane */
  .fo-pane {
    position: relative;
    overflow-y: auto;
    padding: 4px 20px 140px;
  }
  .fo-sec { padding: 18px 0; border-bottom: 1px solid #f2ebe4; }
  .fo-sec:last-child { border-bottom: 0; }
  .fo-sec-title {
    margin: 0 0 12px; font-size: 11.5px; font-weight: 700;
    letter-spacing: .06em; color: #8c827a; text-transform: uppercase;
  }

  /* Radio & checkbox rows */
  .fo-opt {
    display: flex; align-items: center; justify-content: space-between;
    padding: 10px 0; cursor: pointer; font-size: 14.5px; color: #2b2623;
    position: relative;
  }
  .fo-opt input { position: absolute; opacity: 0; pointer-events: none; }
  .fo-radio {
    width: 20px; height: 20px; border-radius: 50%; flex-shrink: 0;
    border: 2px solid #cfc5bc; display: inline-flex; align-items: center; justify-content: center;
    transition: .15s;
  }
  .fo-radio::after {
    content: ""; width: 10px; height: 10px; border-radius: 50%;
    background: var(--o2); transform: scale(0); transition: .15s;
  }
  .fo-opt input:checked + .fo-radio { border-color: var(--o2); }
  .fo-opt input:checked + .fo-radio::after { transform: scale(1); }

  .fo-check {
    width: 20px; height: 20px; border-radius: 6px; flex-shrink: 0;
    border: 2px solid #cfc5bc; display: inline-flex; align-items: center; justify-content: center;
    color: transparent; font-size: 11px; transition: .15s;
  }
  .fo-opt input:checked + .fo-check {
    background: var(--o2); border-color: var(--o2); color: #fff;
  }

  /* Rating segmented bar */
  .fo-seg {
    display: grid; grid-template-columns: 1fr 1fr;
    border: 1.5px solid #e4dbd3; border-radius: 999px; overflow: hidden;
  }
  .fo-seg-btn {
    border: 0; background: #fff; padding: 11px 10px;
    font: inherit; font-size: 13.5px; font-weight: 500; color: var(--txt);
    cursor: pointer; transition: .15s;
  }
  .fo-seg-btn + .fo-seg-btn { border-left: 1.5px solid #e4dbd3; }
  .fo-seg-btn.sel { background: #fff1e8; color: var(--o2); font-weight: 600; }

  /* Price pills */
  .fo-pills { display: flex; flex-wrap: wrap; gap: 10px; }
  .fo-pill {
    padding: 9px 15px; border-radius: 999px;
    border: 1.5px solid #e4dbd3; background: #fff;
    font: inherit; font-size: 13.5px; color: var(--txt);
    cursor: pointer; transition: .15s;
  }
  .fo-pill:hover { border-color: #c9bbb0; }
  .fo-pill.sel {
    background: #fff1e8; border-color: var(--o2);
    color: var(--o2); font-weight: 600;
  }

  /* Categories 3-column circular image grid */
  .fo-cat-grid {
    display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px 10px;
  }
  .fo-cat-card {
    border: 1.5px solid transparent; border-radius: 14px;
    background: #fff; padding: 9px 6px 10px;
    display: flex; flex-direction: column; align-items: center; gap: 7px;
    font: inherit; font-size: 12px; color: var(--txt); cursor: pointer;
    text-align: center; line-height: 1.25; transition: .15s;
  }
  .fo-cat-card:hover { background: #faf7f4; }
  .fo-cat-thumb {
    width: 60px; height: 60px; border-radius: 50%; overflow: hidden;
    background: #fff3e8; border: 2px solid #f0e8e0;
    display: flex; align-items: center; justify-content: center; font-size: 28px;
    flex-shrink: 0;
  }
  .fo-cat-thumb img { width: 100%; height: 100%; object-fit: cover; }
  .fo-cat-card.sel {
    background: #fff1e8; border-color: var(--o2);
    color: var(--o2); font-weight: 600;
  }
  .fo-cat-card.sel .fo-cat-thumb { border-color: var(--o2); }

  /* Sticky footer */
  .fo-foot {
    padding: 12px 18px; border-top: 1px solid #eee7e0; background: #fff;
    display: flex; gap: 12px; align-items: center; flex-shrink: 0;
  }
  .fo-btn-clear {
    padding: 12px 18px; border-radius: 12px; border: 1.5px solid #dfd5cc;
    background: #fff; color: #4a423d; font: inherit; font-size: 14px; font-weight: 600;
    cursor: pointer;
  }
  .fo-btn-apply {
    flex: 1; padding: 12px 18px; border-radius: 12px; border: 0;
    background: linear-gradient(135deg, #ff7a18, var(--o2));
    color: #fff; font: inherit; font-size: 14.5px; font-weight: 600;
    cursor: pointer; box-shadow: 0 6px 18px rgba(255,61,0,.28);
  }

  /* Clear search X inside search box */
  .fo-sb-clear {
    position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
    border: 0; background: #eee7e0; color: #555; width: 22px; height: 22px;
    border-radius: 50%; cursor: pointer; display: none; font-size: 11px;
    align-items: center; justify-content: center;
  }
  .fo-sb-clear.show { display: inline-flex; }
  .tools .sb input { padding-right: 36px; }

  /* Mobile bottom sheet */
  @media (max-width: 600px) {
    .fo-backdrop { align-items: flex-end; padding: 0; }
    .fo-sheet {
      max-width: 100%; height: 86vh;
      border-radius: 22px 22px 0 0;
      animation: foSlideUp .22s ease-out;
    }
    @keyframes foSlideUp {
      from { transform: translateY(100%); }
      to   { transform: translateY(0); }
    }
    .fo-body { grid-template-columns: 92px 1fr; }
    .fo-cat-grid { gap: 10px 6px; }
    .fo-count-note { margin-left: 0; width: 100%; }
  }
</style>

<section class="page-hero">
  <div class="wrap">
    <h1>Our Menu</h1>
    <p>Everything fresh, made to order. Filter by price, category, or search your favourite dish.</p>
  </div>
</section>

<!-- Sticky Search + Quick Filter Chips -->
<div class="menu-bar">
  <div class="wrap">
    <div class="tools">
      <div class="sb">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" id="q" placeholder="Search for 'Biryani'" value="<?= e($q) ?>" autocomplete="off">
        <button type="button" class="fo-sb-clear" id="qClear" aria-label="Clear search"><i class="fa-solid fa-xmark"></i></button>
      </div>
    </div>

    <div class="fo-chips-row">
      <button type="button" class="fo-fchip" id="chipMain" data-jump="sec-sort">
        <i class="fa-solid fa-sliders"></i> Filter <span class="fo-badge" id="foBadge"></span>
      </button>
      <button type="button" class="fo-fchip" id="chipSort" data-jump="sec-sort">
        Sort by <i class="fa-solid fa-chevron-down chev"></i>
      </button>
      <button type="button" class="fo-fchip" id="chipFilter" data-jump="sec-filter">
        Filter by <i class="fa-solid fa-chevron-down chev"></i>
      </button>
      <?php if ($hasRating): ?>
      <button type="button" class="fo-fchip" id="chipRating" data-jump="sec-rating">
        Rating <i class="fa-solid fa-chevron-down chev"></i>
      </button>
      <?php endif; ?>
      <button type="button" class="fo-fchip" id="chipPrice" data-jump="sec-price">
        Price range <i class="fa-solid fa-chevron-down chev"></i>
      </button>
      <button type="button" class="fo-fchip" id="chipCat" data-jump="sec-cat">
        Categories <i class="fa-solid fa-chevron-down chev"></i>
      </button>
    </div>
  </div>
</div>

<!-- Main Menu Content -->
<div class="wrap" style="padding-bottom:60px">
  <div class="fo-summary" id="foSummary"></div>

  <?php foreach ($sections as $s): ?>
    <section class="cat" id="cat-<?= (int)$s['id'] ?>" data-cat-id="<?= (int)$s['id'] ?>">
      <h2><?= cat_emoji($s['title']) ?> <?= e($s['title']) ?> <small class="sec-cnt"><?= count($s['foods']) ?> items</small></h2>
      <div class="grid">
        <?php foreach ($s['foods'] as $i => $f) echo fo_menu_card($f, $i, $hasRating, $hasDiscount); ?>
      </div>
    </section>
  <?php endforeach; ?>

  <div class="empty" id="empty">
    <div style="font-size:54px">&#128533;</div>
    <p>Nothing matches your search or filters.</p>
    <button type="button" class="btn ghost sm" id="emptyReset" style="margin-top:10px">
      <i class="fa-solid fa-rotate-left"></i> Clear all filters
    </button>
  </div>
</div>

<!-- Split-Pane Filter Modal / Bottom Sheet -->
<div class="fo-backdrop" id="foBackdrop" aria-hidden="true">
  <div class="fo-sheet" role="dialog" aria-modal="true" aria-labelledby="foTitle">
    <div class="fo-head">
      <h2 id="foTitle">Filter Foods</h2>
      <button type="button" class="fo-close" id="foClose" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
    </div>

    <div class="fo-body">
      <nav class="fo-nav" aria-label="Filter sections">
        <button type="button" class="fo-nav-btn active" data-target="sec-sort">
          <i class="fa-solid fa-sort"></i><span>Sort by</span>
        </button>
        <button type="button" class="fo-nav-btn" data-target="sec-filter">
          <i class="fa-solid fa-tag"></i><span>Filter by</span>
        </button>
        <?php if ($hasRating): ?>
        <button type="button" class="fo-nav-btn" data-target="sec-rating">
          <i class="fa-regular fa-star"></i><span>Rating</span>
        </button>
        <?php endif; ?>
        <button type="button" class="fo-nav-btn" data-target="sec-price">
          <i class="fa-solid fa-wallet"></i><span>Price range</span>
        </button>
        <button type="button" class="fo-nav-btn" data-target="sec-cat">
          <i class="fa-solid fa-utensils"></i><span>Categories</span>
        </button>
      </nav>

      <div class="fo-pane" id="foPane">
        <!-- Sort by -->
        <section class="fo-sec" id="sec-sort">
          <h3 class="fo-sec-title">Sort by</h3>
          <label class="fo-opt">
            <span>Recommended</span>
            <input type="radio" name="fo_sort" value="def" checked>
            <span class="fo-radio"></span>
          </label>
          <?php if ($hasSold): ?>
          <label class="fo-opt">
            <span>Popularity (Most ordered)</span>
            <input type="radio" name="fo_sort" value="popular">
            <span class="fo-radio"></span>
          </label>
          <?php endif; ?>
          <?php if ($hasRating): ?>
          <label class="fo-opt">
            <span>Rating (Highest first)</span>
            <input type="radio" name="fo_sort" value="rating">
            <span class="fo-radio"></span>
          </label>
          <?php endif; ?>
          <label class="fo-opt">
            <span>Price: Low to High</span>
            <input type="radio" name="fo_sort" value="low">
            <span class="fo-radio"></span>
          </label>
          <label class="fo-opt">
            <span>Price: High to Low</span>
            <input type="radio" name="fo_sort" value="high">
            <span class="fo-radio"></span>
          </label>
        </section>

        <!-- Filter by -->
        <section class="fo-sec" id="sec-filter">
          <h3 class="fo-sec-title">Filter by</h3>
          <?php if ($hasDiscount): ?>
          <label class="fo-opt">
            <span>Items offering Discounts</span>
            <input type="checkbox" id="foDisc">
            <span class="fo-check"><i class="fa-solid fa-check"></i></span>
          </label>
          <?php endif; ?>
          <label class="fo-opt">
            <span>Items with Photos only</span>
            <input type="checkbox" id="foPhoto">
            <span class="fo-check"><i class="fa-solid fa-check"></i></span>
          </label>
        </section>

        <!-- Rating (auto-enabled after running filter_upgrade.sql) -->
        <?php if ($hasRating): ?>
        <section class="fo-sec" id="sec-rating">
          <h3 class="fo-sec-title">Rating</h3>
          <div class="fo-seg">
            <button type="button" class="fo-seg-btn" data-rating="4.5">Above 4.5</button>
            <button type="button" class="fo-seg-btn" data-rating="4">Above 4</button>
          </div>
        </section>
        <?php endif; ?>

        <!-- Price range (single-store adaptation of Delivery fee pills) -->
        <section class="fo-sec" id="sec-price">
          <h3 class="fo-sec-title">Price range</h3>
          <div class="fo-pills">
            <button type="button" class="fo-pill" data-price="under150">Under &#2547;150</button>
            <button type="button" class="fo-pill" data-price="150-300">&#2547;150 &ndash; &#2547;300</button>
            <button type="button" class="fo-pill" data-price="301-500">&#2547;301 &ndash; &#2547;500</button>
            <button type="button" class="fo-pill" data-price="500plus">Above &#2547;500</button>
          </div>
        </section>

        <!-- Categories (3-column circular image grid synced with DB) -->
        <section class="fo-sec" id="sec-cat">
          <h3 class="fo-sec-title">Categories</h3>
          <div class="fo-cat-grid">
            <?php foreach ($sections as $s): ?>
              <button type="button" class="fo-cat-card" data-cat-id="<?= (int)$s['id'] ?>" data-cat-name="<?= e($s['title']) ?>">
                <span class="fo-cat-thumb">
                  <?php if (has_food_photo($s['thumb'] ?? '')): ?>
                    <img src="img/food/<?= e($s['thumb']) ?>" alt="<?= e($s['title']) ?>" loading="lazy">
                  <?php else: ?>
                    <?= cat_emoji($s['title']) ?>
                  <?php endif; ?>
                </span>
                <span><?= e($s['title']) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </section>
      </div>
    </div>

    <div class="fo-foot">
      <button type="button" class="fo-btn-clear" id="foClear">Clear all</button>
      <button type="button" class="fo-btn-apply" id="foApply">Apply Filters</button>
    </div>
  </div>
</div>

<script>
(function () {
  var qBox      = document.getElementById('q');
  var qClear    = document.getElementById('qClear');
  var cards     = [].slice.call(document.querySelectorAll('.food'));
  var sections  = [].slice.call(document.querySelectorAll('section.cat'));
  var empty     = document.getElementById('empty');
  var summary   = document.getElementById('foSummary');
  var backdrop  = document.getElementById('foBackdrop');
  var pane      = document.getElementById('foPane');
  var navBtns   = [].slice.call(document.querySelectorAll('.fo-nav-btn'));
  var paneSecs  = [].slice.call(document.querySelectorAll('#foPane .fo-sec'));
  var segBtns   = [].slice.call(document.querySelectorAll('.fo-seg-btn'));
  var priceBtns = [].slice.call(document.querySelectorAll('.fo-pill'));
  var catBtns   = [].slice.call(document.querySelectorAll('.fo-cat-card'));
  var discEl    = document.getElementById('foDisc');
  var photoEl   = document.getElementById('foPhoto');
  var applyBtn  = document.getElementById('foApply');
  var badge     = document.getElementById('foBadge');

  var priceLabels = {
    'under150': 'Under ৳150',
    '150-300':  '৳150 – ৳300',
    '301-500':  '৳301 – ৳500',
    '500plus':  'Above ৳500'
  };
  var sortLabels = {
    'def':     'Recommended',
    'popular': 'Popularity',
    'rating':  'Highest Rated',
    'low':     'Price: Low to High',
    'high':    'Price: High to Low'
  };

  function emptyState() {
    return { sort: 'def', discount: false, photo: false, rating: 0, price: '', cats: [] };
  }
  var applied = emptyState();
  var draft   = emptyState();
  var lockSpyUntil = 0;

  // 1. Rotating search placeholder (like the video)
  var words = ['Biryani', 'Tehari', 'Burger', 'Pizza', 'Chowmein', 'Kebab', 'Khichuri', 'Coffee'];
  var wIdx = 0;
  setInterval(function () {
    if (document.activeElement !== qBox && !qBox.value) {
      wIdx = (wIdx + 1) % words.length;
      qBox.placeholder = "Search for '" + words[wIdx] + "'";
    }
  }, 2400);

  // 2. Match helper
  function matchesPrice(p, key) {
    if (!key) return true;
    if (key === 'under150') return p < 150;
    if (key === '150-300')  return p >= 150 && p <= 300;
    if (key === '301-500')  return p > 300 && p <= 500;
    if (key === '500plus')  return p > 500;
    return true;
  }

  function cardMatches(c, st, q) {
    if (q && c.dataset.text.indexOf(q) === -1) return false;
    if (st.discount && parseInt(c.dataset.discount, 10) <= 0) return false;
    if (st.photo && c.dataset.photo !== '1') return false;
    if (st.rating > 0 && parseFloat(c.dataset.rating) < st.rating) return false;
    if (!matchesPrice(parseFloat(c.dataset.price), st.price)) return false;
    if (st.cats.length && st.cats.indexOf(c.dataset.cat) === -1) return false;
    return true;
  }

  function countMatches(st) {
    var q = qBox.value.trim().toLowerCase();
    var n = 0;
    cards.forEach(function (c) { if (cardMatches(c, st, q)) n++; });
    return n;
  }

  // 3. Apply & render cards, sorting, chips, active pills
  function render() {
    var q = qBox.value.trim().toLowerCase();
    qClear.classList.toggle('show', qBox.value.length > 0);

    var shownTotal = 0;
    sections.forEach(function (s) {
      var grid = s.querySelector('.grid');
      var list = [].slice.call(grid.children);

      list.sort(function (a, b) {
        if (applied.sort === 'low')     return parseFloat(a.dataset.price) - parseFloat(b.dataset.price);
        if (applied.sort === 'high')    return parseFloat(b.dataset.price) - parseFloat(a.dataset.price);
        if (applied.sort === 'rating')  return (parseFloat(b.dataset.rating) - parseFloat(a.dataset.rating)) || (parseInt(a.dataset.i, 10) - parseInt(b.dataset.i, 10));
        if (applied.sort === 'popular') return (parseInt(b.dataset.sold, 10) - parseInt(a.dataset.sold, 10)) || (parseInt(a.dataset.i, 10) - parseInt(b.dataset.i, 10));
        return parseInt(a.dataset.i, 10) - parseInt(b.dataset.i, 10);
      });

      var secShown = 0;
      list.forEach(function (c) {
        grid.appendChild(c);
        var ok = cardMatches(c, applied, q);
        c.style.display = ok ? '' : 'none';
        if (ok) { secShown++; shownTotal++; }
      });

      s.style.display = secShown > 0 ? '' : 'none';
      var cntEl = s.querySelector('.sec-cnt');
      if (cntEl) cntEl.textContent = secShown + (secShown === 1 ? ' item' : ' items');
    });

    empty.style.display = shownTotal === 0 ? 'block' : 'none';
    updateChipsAndSummary(shownTotal);
  }

  function updateChipsAndSummary(shownTotal) {
    var activeCount =
      (applied.sort !== 'def' ? 1 : 0) +
      (applied.discount ? 1 : 0) +
      (applied.photo ? 1 : 0) +
      (applied.rating > 0 ? 1 : 0) +
      (applied.price ? 1 : 0) +
      applied.cats.length;

    badge.textContent = activeCount > 0 ? String(activeCount) : '';
    document.getElementById('chipMain').classList.toggle('active', activeCount > 0);
    document.getElementById('chipSort').classList.toggle('active', applied.sort !== 'def');
    document.getElementById('chipFilter').classList.toggle('active', applied.discount || applied.photo);
    var rChip = document.getElementById('chipRating');
    if (rChip) rChip.classList.toggle('active', applied.rating > 0);
    document.getElementById('chipPrice').classList.toggle('active', !!applied.price);
    document.getElementById('chipCat').classList.toggle('active', applied.cats.length > 0);

    var q = qBox.value.trim();
    if (activeCount === 0 && !q) {
      summary.classList.remove('show');
      summary.innerHTML = '';
      return;
    }

    summary.innerHTML = '';
    function addTag(label, onRemove) {
      var sp = document.createElement('span');
      sp.className = 'fo-tag-pill';
      sp.appendChild(document.createTextNode(label + ' '));
      var b = document.createElement('button');
      b.type = 'button';
      b.setAttribute('aria-label', 'Remove ' + label);
      b.innerHTML = '&times;';
      b.addEventListener('click', onRemove);
      sp.appendChild(b);
      summary.appendChild(sp);
    }

    if (q) addTag('"' + q + '"', function () { qBox.value = ''; render(); });
    if (applied.sort !== 'def') addTag('Sort: ' + sortLabels[applied.sort], function () { applied.sort = 'def'; render(); });
    if (applied.discount) addTag('Discounts', function () { applied.discount = false; render(); });
    if (applied.photo) addTag('With photos', function () { applied.photo = false; render(); });
    if (applied.rating > 0) addTag('Above ' + applied.rating + ' ★', function () { applied.rating = 0; render(); });
    if (applied.price) addTag(priceLabels[applied.price], function () { applied.price = ''; render(); });
    applied.cats.forEach(function (cid) {
      var btn = document.querySelector('.fo-cat-card[data-cat-id="' + cid + '"]');
      var nm = btn ? btn.dataset.catName : 'Category';
      addTag(nm, function () {
        applied.cats = applied.cats.filter(function (x) { return x !== cid; });
        render();
      });
    });

    var clr = document.createElement('button');
    clr.type = 'button';
    clr.className = 'fo-reset-link';
    clr.textContent = 'Clear all';
    clr.addEventListener('click', resetAll);
    summary.appendChild(clr);

    var cnt = document.createElement('span');
    cnt.className = 'fo-count-note';
    cnt.textContent = shownTotal + (shownTotal === 1 ? ' item found' : ' items found');
    summary.appendChild(cnt);

    summary.classList.add('show');
  }

  function resetAll() {
    qBox.value = '';
    applied = emptyState();
    draft   = emptyState();
    render();
  }

  // 4. Sync modal UI <-> draft state
  function syncModalUI() {
    var sr = document.querySelector('input[name="fo_sort"][value="' + draft.sort + '"]')
          || document.querySelector('input[name="fo_sort"][value="def"]');
    if (sr) sr.checked = true;
    if (discEl) discEl.checked = draft.discount;
    if (photoEl) photoEl.checked = draft.photo;
    segBtns.forEach(function (b) {
      b.classList.toggle('sel', parseFloat(b.dataset.rating) === draft.rating);
    });
    priceBtns.forEach(function (b) {
      b.classList.toggle('sel', b.dataset.price === draft.price);
    });
    catBtns.forEach(function (b) {
      b.classList.toggle('sel', draft.cats.indexOf(b.dataset.catId) !== -1);
    });
    updateApplyLabel();
  }

  function updateApplyLabel() {
    var n = countMatches(draft);
    applyBtn.textContent = n === 0 ? 'No items match (Show 0)' : 'Show ' + n + (n === 1 ? ' item' : ' items');
  }

  function setActiveNav(id) {
    navBtns.forEach(function (b) {
      b.classList.toggle('active', b.dataset.target === id);
    });
  }

  function jumpToSection(id, smooth) {
    var el = document.getElementById(id);
    if (!el) return;
    lockSpyUntil = Date.now() + 450;
    setActiveNav(id);
    pane.scrollTo({ top: Math.max(0, el.offsetTop - 4), behavior: smooth ? 'smooth' : 'auto' });
  }

  function openModal(targetId) {
    draft = {
      sort: applied.sort,
      discount: applied.discount,
      photo: applied.photo,
      rating: applied.rating,
      price: applied.price,
      cats: applied.cats.slice()
    };
    syncModalUI();
    backdrop.classList.add('open');
    backdrop.setAttribute('aria-hidden', 'false');
    document.body.classList.add('fo-lock');
    if (targetId && document.getElementById(targetId)) {
      requestAnimationFrame(function () { jumpToSection(targetId, false); });
    }
  }

  function closeModal() {
    backdrop.classList.remove('open');
    backdrop.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('fo-lock');
  }

  // Events: chips, close, ESC, backdrop
  [].slice.call(document.querySelectorAll('.fo-fchip[data-jump]')).forEach(function (ch) {
    ch.addEventListener('click', function () { openModal(ch.dataset.jump); });
  });
  document.getElementById('foClose').addEventListener('click', closeModal);
  backdrop.addEventListener('click', function (e) { if (e.target === backdrop) closeModal(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && backdrop.classList.contains('open')) closeModal();
  });

  // Left sidebar clicks + ScrollSpy on right pane
  navBtns.forEach(function (b) {
    b.addEventListener('click', function () { jumpToSection(b.dataset.target, true); });
  });
  pane.addEventListener('scroll', function () {
    if (Date.now() < lockSpyUntil) return;
    var atBottom = pane.scrollTop + pane.clientHeight >= pane.scrollHeight - 10;
    if (atBottom && paneSecs.length) {
      setActiveNav(paneSecs[paneSecs.length - 1].id);
      return;
    }
    var cur = paneSecs[0].id;
    paneSecs.forEach(function (sec) {
      if (sec.offsetTop - 44 <= pane.scrollTop) cur = sec.id;
    });
    setActiveNav(cur);
  });

  // Modal controls update draft + live item count
  [].slice.call(document.querySelectorAll('input[name="fo_sort"]')).forEach(function (r) {
    r.addEventListener('change', function () { draft.sort = r.value; updateApplyLabel(); });
  });
  if (discEl)  discEl.addEventListener('change', function () { draft.discount = discEl.checked; updateApplyLabel(); });
  if (photoEl) photoEl.addEventListener('change', function () { draft.photo = photoEl.checked; updateApplyLabel(); });

  segBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      var val = parseFloat(b.dataset.rating);
      draft.rating = (draft.rating === val) ? 0 : val;
      syncModalUI();
    });
  });
  priceBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      draft.price = (draft.price === b.dataset.price) ? '' : b.dataset.price;
      syncModalUI();
    });
  });
  catBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      var id = b.dataset.catId;
      var ix = draft.cats.indexOf(id);
      if (ix === -1) draft.cats.push(id); else draft.cats.splice(ix, 1);
      syncModalUI();
    });
  });

  document.getElementById('foClear').addEventListener('click', function () {
    draft = emptyState();
    syncModalUI();
  });
  applyBtn.addEventListener('click', function () {
    applied = {
      sort: draft.sort,
      discount: draft.discount,
      photo: draft.photo,
      rating: draft.rating,
      price: draft.price,
      cats: draft.cats.slice()
    };
    closeModal();
    render();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });

  // Search box + clear buttons
  qBox.addEventListener('input', render);
  qClear.addEventListener('click', function () { qBox.value = ''; render(); qBox.focus(); });
  document.getElementById('emptyReset').addEventListener('click', resetAll);

  // Initial render (preserves ?q= search from index.php)
  render();

  // Existing + / - / Add to cart buttons (unchanged behavior)
  document.addEventListener('click', function (ev) {
    var card = ev.target.closest('.food');
    if (!card) return;
    var qv = card.querySelector('.qv');
    var n = parseInt(qv.textContent, 10) || 1;
    if (ev.target.closest('.plus'))  { qv.textContent = Math.min(10, n + 1); return; }
    if (ev.target.closest('.minus')) { qv.textContent = Math.max(1, n - 1); return; }
    var btn = ev.target.closest('.add');
    if (!btn) return;
    btn.disabled = true;
    cartCall({ action: 'add', id: card.dataset.id, qty: n }).then(function (d) {
      btn.disabled = false;
      if (!d.ok) { toast(d.msg || 'Could not add', true); return; }
      setBadge(d.count);
      qv.textContent = 1;
      toast(card.querySelector('h3').textContent + ' added to cart');
      btn.classList.add('done');
      setTimeout(function () { btn.classList.remove('done'); }, 900);
    }).catch(function () { btn.disabled = false; toast('Network problem, try again', true); });
  });
})();
</script>
<?php site_foot();