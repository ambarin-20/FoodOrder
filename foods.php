<?php
require 'site_lib.php';

$cats = $pdo->query("SELECT id, title FROM categories WHERE active = 'Yes' ORDER BY id")->fetchAll();
$foods = $pdo->query("SELECT f.id, f.title, f.description, f.price, f.image_name, f.category_id, c.title AS cat
                      FROM foods f LEFT JOIN categories c ON c.id = f.category_id
                      WHERE f.active = 'Yes' ORDER BY f.id")->fetchAll();

// group the foods by category
$byCat = [];
foreach ($foods as $f) $byCat[(int)$f['category_id']][] = $f;

$sections = [];
foreach ($cats as $c) {
    if (!empty($byCat[(int)$c['id']])) {
        $sections[] = ['id' => (int)$c['id'], 'title' => $c['title'], 'foods' => $byCat[(int)$c['id']]];
        unset($byCat[(int)$c['id']]);
    }
}
$others = [];
foreach ($byCat as $list) foreach ($list as $f) $others[] = $f;   // foods without a (visible) category
if ($others) $sections[] = ['id' => 0, 'title' => 'More foods', 'foods' => $others];

$q = trim($_GET['q'] ?? '');

site_head('Menu', 'menu'); ?>

<section class="page-hero">
  <div class="wrap"><h1>Our Menu</h1><p>Everything fresh, made to order. Tap a category to jump straight to it.</p></div>
</section>

<div class="menu-bar">
  <div class="wrap">
    <div class="tools">
      <div class="sb"><i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" id="q" placeholder="Search the menu..." value="<?= e($q) ?>" autocomplete="off"></div>
      <select id="sort" aria-label="Sort">
        <option value="def">Sort: Recommended</option>
        <option value="low">Price: low to high</option>
        <option value="high">Price: high to low</option>
      </select>
    </div>
    <div class="chips" id="chips">
      <?php foreach ($sections as $s): ?>
        <a class="chip" href="#cat-<?= (int)$s['id'] ?>" data-target="cat-<?= (int)$s['id'] ?>"><?= cat_emoji($s['title']) ?> <?= e($s['title']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="wrap" style="padding-bottom:60px">
  <?php foreach ($sections as $s): ?>
    <section class="cat" id="cat-<?= (int)$s['id'] ?>">
      <h2><?= cat_emoji($s['title']) ?> <?= e($s['title']) ?> <small><?= count($s['foods']) ?> items</small></h2>
      <div class="grid">
        <?php foreach ($s['foods'] as $i => $f) echo food_card($f, $i); ?>
      </div>
    </section>
  <?php endforeach; ?>
  <div class="empty" id="empty"><div style="font-size:54px">&#128533;</div><p>Nothing matches your search. Try another word.</p></div>
</div>

<script>
(function () {
  var cards = [].slice.call(document.querySelectorAll('.food'));
  var sections = [].slice.call(document.querySelectorAll('section.cat'));
  var qBox = document.getElementById('q');
  var sortSel = document.getElementById('sort');
  var empty = document.getElementById('empty');
  var chips = [].slice.call(document.querySelectorAll('.chip'));

  function applyFilter() {
    var q = qBox.value.trim().toLowerCase();
    var shown = 0;
    cards.forEach(function (c) {
      var ok = !q || c.dataset.text.indexOf(q) !== -1;
      c.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    sections.forEach(function (s) {
      var any = [].some.call(s.querySelectorAll('.food'), function (c) { return c.style.display !== 'none'; });
      s.style.display = any ? '' : 'none';
    });
    chips.forEach(function (ch) {
      var s = document.getElementById(ch.dataset.target);
      ch.style.display = (s && s.style.display === 'none') ? 'none' : '';
    });
    empty.style.display = shown === 0 ? 'block' : 'none';
  }

  function applySort() {
    var m = sortSel.value;
    sections.forEach(function (s) {
      var g = s.querySelector('.grid');
      var arr = [].slice.call(g.children);
      arr.sort(function (a, b) {
        if (m === 'low') return a.dataset.price - b.dataset.price;
        if (m === 'high') return b.dataset.price - a.dataset.price;
        return a.dataset.i - b.dataset.i;
      });
      arr.forEach(function (c) { g.appendChild(c); });
    });
  }

  qBox.addEventListener('input', applyFilter);
  sortSel.addEventListener('change', applySort);
  applyFilter();

  // highlight the chip of the category you are looking at
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        chips.forEach(function (ch) {
          var on = ch.dataset.target === en.target.id;
          ch.classList.toggle('on', on);
          if (on) {
            var box = document.getElementById('chips');
            box.scrollLeft = ch.offsetLeft - 20;
          }
        });
      });
    }, { rootMargin: '-45% 0px -50% 0px' });
    sections.forEach(function (s) { io.observe(s); });
  }

  // + / - / Add buttons
  document.addEventListener('click', function (ev) {
    var card = ev.target.closest('.food');
    if (!card) return;
    var qv = card.querySelector('.qv');
    var n = parseInt(qv.textContent, 10);
    if (ev.target.closest('.plus')) { qv.textContent = Math.min(10, n + 1); return; }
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