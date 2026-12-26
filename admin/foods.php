<?php
require __DIR__ . '/admin_lib.php';
require_admin();

$hasDisc   = admin_has_col($pdo, 'foods', 'discount_percent');
$hasRating = admin_has_col($pdo, 'foods', 'rating');
$hasRevTbl = admin_has_table($pdo, 'food_reviews');

/* ---------- Handle POST (Add / Edit / Toggle Active) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_active') {
        $fid = (int)($_POST['id'] ?? 0);
        $cur = $_POST['current'] ?? 'Yes';
        $next = ($cur === 'Yes') ? 'No' : 'Yes';
        $pdo->prepare("UPDATE foods SET active = ? WHERE id = ?")->execute([$next, $fid]);
        $_SESSION['flash'] = 'Dish visibility updated.';
        header('Location: foods.php');
        exit;
    }

    if ($action === 'save_food') {
        $fid   = (int)($_POST['id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $catId = (int)($_POST['category_id'] ?? 0);
        $price = max(0, (float)($_POST['price'] ?? 0));
        $disc  = max(0, min(90, (int)($_POST['discount_percent'] ?? 0)));
        $rate  = max(0, min(5, (float)($_POST['rating'] ?? 4.4)));
        $desc  = trim((string)($_POST['description'] ?? ''));
        $act   = (($_POST['active'] ?? 'Yes') === 'No') ? 'No' : 'Yes';

        if ($title === '' || $price <= 0) {
            $_SESSION['flash_err'] = 'Please enter a valid dish name and price.';
            header('Location: foods.php');
            exit;
        }

        // Optional image upload
        $uploadedName = null;
        if (!empty($_FILES['image']['name']) && ($_FILES['image']['error'] ?? 4) === UPLOAD_ERR_OK) {
            $tmp  = $_FILES['image']['tmp_name'];
            $size = (int)($_FILES['image']['size'] ?? 0);
            $ext  = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            if ($size <= 5 * 1024 * 1024 && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && @getimagesize($tmp)) {
                $dir = __DIR__ . '/../img/food';
                if (!is_dir($dir)) @mkdir($dir, 0775, true);
                $safeName = 'food_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($tmp, $dir . '/' . $safeName)) {
                    $uploadedName = $safeName;
                }
            } else {
                $_SESSION['flash_err'] = 'Invalid image (use JPG/PNG/WEBP under 5 MB).';
                header('Location: foods.php');
                exit;
            }
        }

        $data = [
            'title'       => $title,
            'description' => $desc,
            'price'       => $price,
            'category_id' => $catId,
            'active'      => $act,
        ];
        if ($hasDisc)   $data['discount_percent'] = $disc;
        if ($hasRating) $data['rating']           = $rate;
        if ($uploadedName !== null) $data['image_name'] = $uploadedName;

        if ($fid > 0) {
            $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($data)));
            $vals = array_values($data);
            $vals[] = $fid;
            $pdo->prepare("UPDATE foods SET $sets WHERE id = ?")->execute($vals);
            $_SESSION['flash'] = "Updated \"$title\".";
        } else {
            if (!isset($data['image_name'])) $data['image_name'] = '';
            $cols = '`' . implode('`,`', array_keys($data)) . '`';
            $ph   = implode(',', array_fill(0, count($data), '?'));
            $pdo->prepare("INSERT INTO foods ($cols) VALUES ($ph)")->execute(array_values($data));
            $_SESSION['flash'] = "Added new dish \"$title\".";
        }
        header('Location: foods.php');
        exit;
    }
}

$cats = $pdo->query("SELECT id, title FROM categories ORDER BY id")->fetchAll();
$extra = ($hasDisc ? ', f.discount_percent' : ', 0 AS discount_percent')
       . ($hasRating ? ', f.rating' : ', 0 AS rating');
$foods = $pdo->query("
    SELECT f.id, f.title, f.description, f.price, f.image_name, f.category_id, f.active, c.title AS cat $extra
    FROM foods f
    LEFT JOIN categories c ON c.id = f.category_id
    ORDER BY f.id DESC
")->fetchAll();

$revMap = [];
if ($hasRevTbl) {
    foreach ($pdo->query("SELECT food_id, COUNT(*) AS cnt, ROUND(AVG(rating),1) AS avg_r FROM food_reviews GROUP BY food_id")->fetchAll() as $r) {
        $revMap[(int)$r['food_id']] = $r;
    }
}

$activeCnt = count(array_filter($foods, fn($f) => ($f['active'] ?? '') === 'Yes'));
$discCnt   = count(array_filter($foods, fn($f) => (int)($f['discount_percent'] ?? 0) > 0));

admin_head('Foods & Discounts', 'foods'); ?>

<div class="fo-head-row">
  <div>
    <h1 class="fo-title">Foods &amp; Discounts</h1>
    <p class="fo-sub">Edit menu pricing, manage real discount percentages, and add new dishes.</p>
  </div>
  <button type="button" class="fo-btn primary" id="openAddFood"><i class="fa-solid fa-plus"></i> Add Food</button>
</div>

<section class="fo-kpis">
  <div class="fo-kpi"><div class="fo-kpi-top"><span>Total Dishes</span><span class="fo-kpi-ic"><i class="fa-solid fa-utensils"></i></span></div><b><?= count($foods) ?></b><small><?= count($cats) ?> categories</small></div>
  <div class="fo-kpi"><div class="fo-kpi-top"><span>Active on Menu</span><span class="fo-kpi-ic"><i class="fa-solid fa-circle-check"></i></span></div><b><?= $activeCnt ?></b><small><?= count($foods) - $activeCnt ?> hidden</small></div>
  <div class="fo-kpi"><div class="fo-kpi-top"><span>Discounted Items</span><span class="fo-kpi-ic"><i class="fa-solid fa-percent"></i></span></div><b><?= $discCnt ?></b><small><?= $hasDisc ? 'Live on cart &amp; checkout' : 'Run upgrade_v2.sql to enable' ?></small></div>
</section>

<section class="fo-controls">
  <div class="fo-segbar" id="foodTabs">
    <button type="button" class="on" data-tab="All">All <span class="fo-seg-cnt"><?= count($foods) ?></span></button>
    <button type="button" data-tab="Yes">Active <span class="fo-seg-cnt"><?= $activeCnt ?></span></button>
    <button type="button" data-tab="Disc">Discounted <span class="fo-seg-cnt"><?= $discCnt ?></span></button>
    <button type="button" data-tab="No">Hidden <span class="fo-seg-cnt"><?= count($foods) - $activeCnt ?></span></button>
  </div>
  <div class="fo-search">
    <i class="fa-solid fa-magnifying-glass"></i>
    <input type="text" id="foodSearch" placeholder="Search dish or category...">
  </div>
</section>

<div class="fo-panel">
  <div class="fo-table-wrap">
    <table class="fo-table" id="foodTable">
      <thead>
        <tr>
          <th style="width:68px"></th>
          <th>Dish &amp; Category</th>
          <th>Price / Discount</th>
          <th>Rating</th>
          <th>Status</th>
          <th style="text-align:right">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($foods as $f):
        $fid  = (int)$f['id'];
        $orig = (float)$f['price'];
        $disc = max(0, min(90, (int)($f['discount_percent'] ?? 0)));
        $fin  = admin_discount_price($orig, $disc);
        $img  = trim((string)($f['image_name'] ?? ''));
        $rv   = $revMap[$fid] ?? null;
        $rate = $rv ? (float)$rv['avg_r'] : (float)($f['rating'] ?? 0);
        $rCnt = $rv ? (int)$rv['cnt'] : 0;
        $hay  = strtolower(($f['title'] ?? '') . ' ' . ($f['cat'] ?? '') . ' ' . ($f['description'] ?? ''));
      ?>
        <tr data-active="<?= e($f['active'] ?? 'Yes') ?>" data-disc="<?= $disc ?>" data-text="<?= e($hay) ?>">
          <td>
            <?php if ($img !== '' && is_file(__DIR__ . '/../img/food/' . $img)): ?>
              <img src="../img/food/<?= e($img) ?>" alt="" style="width:46px;height:46px;border-radius:10px;object-fit:cover;display:block">
            <?php else: ?>
              <div style="width:46px;height:46px;border-radius:10px;background:var(--surface-2);display:flex;align-items:center;justify-content:center;font-size:20px"><?= admin_food_emoji($f['cat'] ?? $f['title']) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <strong style="color:var(--text)"><?= e($f['title']) ?></strong>
            <div style="font-size:11.5px;color:var(--muted)"><?= e($f['cat'] ?? 'Uncategorized') ?></div>
          </td>
          <td>
            <strong class="mono" style="color:var(--accent)"><?= tk($fin) ?></strong>
            <?php if ($disc > 0): ?>
              <del class="mono" style="font-size:11px;color:var(--muted);margin-left:5px"><?= tk($orig) ?></del>
              <div><span class="fo-pill st-transit" style="padding:2px 8px;font-size:10px;margin-top:3px"><?= $disc ?>% OFF</span></div>
            <?php endif; ?>
          </td>
          <td>
            <span style="color:var(--amber-tx);font-weight:600"><i class="fa-solid fa-star" style="font-size:11px"></i> <?= $rate > 0 ? number_format($rate, 1) : '—' ?></span>
            <?php if ($rCnt > 0): ?><div style="font-size:11px;color:var(--muted)"><?= $rCnt ?> review<?= $rCnt > 1 ? 's' : '' ?></div><?php endif; ?>
          </td>
          <td><?= status_badge((string)($f['active'] ?? 'Yes')) ?></td>
          <td style="text-align:right;white-space:nowrap">
            <button type="button" class="fo-btn ghost sm edit-food-btn"
              data-food="<?= e(json_encode([
                'id' => $fid,
                'title' => $f['title'],
                'category_id' => (int)$f['category_id'],
                'price' => $orig,
                'discount_percent' => $disc,
                'rating' => $rate,
                'active' => $f['active'] ?? 'Yes',
                'description' => $f['description'] ?? '',
              ])) ?>">
              <i class="fa-solid fa-pen"></i> Edit
            </button>
            <form method="POST" style="display:inline;margin:0">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_active">
              <input type="hidden" name="id" value="<?= $fid ?>">
              <input type="hidden" name="current" value="<?= e($f['active'] ?? 'Yes') ?>">
              <button type="submit" class="fo-btn ghost sm" title="Show/Hide on menu">
                <i class="fa-solid <?= ($f['active'] ?? 'Yes') === 'Yes' ? 'fa-eye-slash' : 'fa-eye' ?>"></i>
              </button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add / Edit Food Modal -->
<div class="fo-modal-bg" id="foodModal" aria-hidden="true">
  <div class="fo-modal" role="dialog" aria-modal="true">
    <div class="fo-modal-hd">
      <h3 id="foodModalTitle">Add New Food</h3>
      <button type="button" class="fo-btn ghost sm" id="closeFoodModal"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_food">
      <input type="hidden" name="id" id="f_id" value="0">

      <label class="fo-label">Dish Title</label>
      <input class="fo-input" type="text" name="title" id="f_title" required>

      <div class="fo-two">
        <div>
          <label class="fo-label">Category</label>
          <select class="fo-select" name="category_id" id="f_cat">
            <?php foreach ($cats as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= e($c['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="fo-label">Visibility</label>
          <select class="fo-select" name="active" id="f_active">
            <option value="Yes">Active (Visible)</option>
            <option value="No">Hidden</option>
          </select>
        </div>
      </div>

      <div class="fo-two">
        <div>
          <label class="fo-label">Original Price (&#2547;)</label>
          <input class="fo-input" type="number" step="0.01" min="1" name="price" id="f_price" required>
        </div>
        <div>
          <label class="fo-label">Discount % (0–90)</label>
          <input class="fo-input" type="number" min="0" max="90" name="discount_percent" id="f_disc" value="0" <?= $hasDisc ? '' : 'disabled' ?>>
        </div>
      </div>

      <div class="fo-two">
        <div>
          <label class="fo-label">Base Rating (0–5)</label>
          <input class="fo-input" type="number" step="0.1" min="0" max="5" name="rating" id="f_rate" value="4.4" <?= $hasRating ? '' : 'disabled' ?>>
        </div>
        <div>
          <label class="fo-label">Dish Photo (optional)</label>
          <input class="fo-input" type="file" name="image" accept=".jpg,.jpeg,.png,.webp" style="padding:6px 10px">
        </div>
      </div>

      <label class="fo-label">Description</label>
      <textarea class="fo-textarea" name="description" id="f_desc" rows="3"></textarea>

      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:18px">
        <button type="button" class="fo-btn ghost" id="cancelFoodModal">Cancel</button>
        <button type="submit" class="fo-btn primary"><i class="fa-solid fa-floppy-disk"></i> Save Dish</button>
      </div>
    </form>
  </div>
</div>

<script>
(function(){
  var tab = 'All';
  var qEl = document.getElementById('foodSearch');
  var rows = [].slice.call(document.querySelectorAll('#foodTable tbody tr'));
  function apply(){
    var q = (qEl.value || '').trim().toLowerCase();
    rows.forEach(function(tr){
      var okT = (tab === 'All') || (tab === 'Disc' ? parseInt(tr.dataset.disc,10) > 0 : tr.dataset.active === tab);
      var okQ = !q || tr.dataset.text.indexOf(q) !== -1;
      tr.style.display = (okT && okQ) ? '' : 'none';
    });
  }
  [].slice.call(document.querySelectorAll('#foodTabs button')).forEach(function(b){
    b.addEventListener('click', function(){
      [].slice.call(document.querySelectorAll('#foodTabs button')).forEach(function(x){ x.classList.remove('on'); });
      b.classList.add('on'); tab = b.dataset.tab; apply();
    });
  });
  if (qEl) qEl.addEventListener('input', apply);

  var modal = document.getElementById('foodModal');
  function openM(){ modal.classList.add('open'); modal.setAttribute('aria-hidden','false'); document.body.classList.add('fo-lock'); }
  function closeM(){ modal.classList.remove('open'); modal.setAttribute('aria-hidden','true'); document.body.classList.remove('fo-lock'); }
  document.getElementById('closeFoodModal').addEventListener('click', closeM);
  document.getElementById('cancelFoodModal').addEventListener('click', closeM);
  modal.addEventListener('click', function(ev){ if (ev.target === modal) closeM(); });

  document.getElementById('openAddFood').addEventListener('click', function(){
    document.getElementById('foodModalTitle').textContent = 'Add New Food';
    document.getElementById('f_id').value = 0;
    document.getElementById('f_title').value = '';
    document.getElementById('f_price').value = '';
    document.getElementById('f_disc').value = 0;
    document.getElementById('f_rate').value = 4.4;
    document.getElementById('f_active').value = 'Yes';
    document.getElementById('f_desc').value = '';
    openM();
  });

  [].slice.call(document.querySelectorAll('.edit-food-btn')).forEach(function(btn){
    btn.addEventListener('click', function(){
      var d = JSON.parse(btn.dataset.food || '{}');
      document.getElementById('foodModalTitle').textContent = 'Edit Dish #' + d.id;
      document.getElementById('f_id').value = d.id || 0;
      document.getElementById('f_title').value = d.title || '';
      document.getElementById('f_cat').value = d.category_id || '';
      document.getElementById('f_price').value = d.price || '';
      document.getElementById('f_disc').value = d.discount_percent || 0;
      document.getElementById('f_rate').value = d.rating || 4.4;
      document.getElementById('f_active').value = d.active || 'Yes';
      document.getElementById('f_desc').value = d.description || '';
      openM();
    });
  });
})();
</script>
<?php admin_foot();