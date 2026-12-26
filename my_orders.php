<?php
date_default_timezone_set('Asia/Dhaka');
require __DIR__ . '/site_lib.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

/* ---------- Helper Functions ---------- */
function oh_code(int $id): string {
    return 'FO-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

function oh_fmt_time(?string $ts, string $fallback = ''): string {
    if (!$ts || trim($ts) === '' || strpos($ts, '0000-00-00') === 0) {
        return $fallback;
    }
    $t = strtotime($ts);
    if (!$t) return $fallback;

    $today     = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $day       = date('Y-m-d', $t);

    if ($day === $today)     return 'Today, ' . date('g:i A', $t);
    if ($day === $yesterday) return 'Yesterday, ' . date('g:i A', $t);
    return date('d M Y, g:i A', $t);
}

function oh_status_badge(string $s): string {
    switch ($s) {
        case 'Pending':
            return '<span class="oh-badge b-pending"><i class="fa-regular fa-clock"></i> Pending</span>';
        case 'Confirmed':
            return '<span class="oh-badge b-confirmed"><i class="fa-regular fa-circle-check"></i> Confirmed</span>';
        case 'Preparing':
            return '<span class="oh-badge b-preparing"><i class="fa-solid fa-fire-burner"></i> Preparing</span>';
        case 'Ready':
            return '<span class="oh-badge b-ready"><i class="fa-solid fa-bag-shopping"></i> Ready</span>';
        case 'Out for Delivery':
            return '<span class="oh-badge b-transit"><i class="fa-solid fa-motorcycle"></i> Out for Delivery</span>';
        case 'Delivered':
            return '<span class="oh-badge b-done"><i class="fa-solid fa-circle-check"></i> Delivered</span>';
        case 'Cancelled':
            return '<span class="oh-badge b-cancel"><i class="fa-regular fa-circle-xmark"></i> Cancelled</span>';
        default:
            return '<span class="oh-badge b-gray">' . e($s) . '</span>';
    }
}

function oh_pay_badge(string $p): string {
    if ($p === 'Paid') return '<span class="oh-pay p-paid">Paid</span>';
    if ($p === 'Cancelled' || $p === 'Failed') return '<span class="oh-pay p-bad">' . e($p) . '</span>';
    return '<span class="oh-pay p-unpaid">' . e($p !== '' ? $p : 'Unpaid') . '</span>';
}

function oh_build_timeline(array $o): array {
    $status = trim((string)($o['status'] ?? 'Pending'));
    if ($status === '') $status = 'Pending';

    $createdAt   = $o['created_at'] ?? null;
    $confirmedAt = $o['confirmed_at'] ?? null;
    $preparingAt = $o['preparing_at'] ?? null;
    $readyAt     = $o['ready_at'] ?? null;
    $dispatchAt  = $o['out_for_delivery_at'] ?? null;
    $deliveredAt = $o['delivered_at'] ?? null;
    $updatedAt   = $o['status_updated_at'] ?? null;
    $eta         = trim((string)($o['eta_minutes'] ?? ''));

    if ($status === 'Cancelled') {
        return [
            [
                'title' => 'Order Placed',
                'date'  => oh_fmt_time($createdAt, 'Recorded'),
                'state' => 'completed',
                'icon'  => 'fa-clipboard-check',
            ],
            [
                'title' => 'Order Cancelled',
                'date'  => oh_fmt_time($updatedAt, 'This order was cancelled'),
                'state' => 'cancelled',
                'icon'  => 'fa-xmark',
            ],
        ];
    }

    $defs = [
        ['title' => 'Order Placed',     'icon' => 'fa-clipboard-check',   'ts' => $createdAt,   'wait' => 'Pending'],
        ['title' => 'Order Confirmed',  'icon' => 'fa-check-double',      'ts' => $confirmedAt, 'wait' => 'Awaiting confirmation'],
        ['title' => 'Preparing Food',   'icon' => 'fa-fire-burner',       'ts' => $preparingAt, 'wait' => 'Up next'],
        ['title' => 'Ready for Pickup', 'icon' => 'fa-bag-shopping',      'ts' => $readyAt,     'wait' => 'Upcoming'],
        ['title' => 'Out for Delivery', 'icon' => 'fa-motorcycle',        'ts' => $dispatchAt,  'wait' => 'Upcoming'],
        ['title' => 'Delivered',        'icon' => 'fa-house-circle-check','ts' => $deliveredAt, 'wait' => $eta !== '' ? "Est. $eta" : 'Expected soon'],
    ];

    $stageMap = [
        'Pending'          => 1,
        'Confirmed'        => 2,
        'Preparing'        => 2,
        'Ready'            => 4,
        'Out for Delivery' => 4,
        'Delivered'        => 6,
    ];
    $activeIdx = $stageMap[$status] ?? 1;

    $items = [];
    foreach ($defs as $i => $d) {
        if ($status === 'Delivered' || $i < $activeIdx) {
            $state = 'completed';
            if ($i === 0) {
                $date = oh_fmt_time($d['ts'], 'Order received');
            } elseif ($status === 'Delivered' && $i === 5) {
                $date = oh_fmt_time($d['ts'], 'Delivered to your door');
            } else {
                $date = oh_fmt_time($d['ts'], 'Completed');
            }
        } elseif ($i === $activeIdx) {
            $state = 'in-progress';
            $tsTxt = oh_fmt_time($d['ts']);

            if ($status === 'Pending' && $i === 1) {
                $date = 'Awaiting restaurant confirmation';
            } elseif ($status === 'Confirmed' && $i === 2) {
                $date = 'Order confirmed · Starting preparation soon';
            } elseif ($status === 'Preparing' && $i === 2) {
                $date = $tsTxt !== '' ? "$tsTxt · Being cooked fresh" : 'Being cooked fresh';
            } elseif ($status === 'Ready' && $i === 4) {
                $date = 'Food is ready · Waiting for rider pickup';
            } elseif ($status === 'Out for Delivery' && $i === 4) {
                $msg = $eta !== '' ? "Rider on the way · ETA $eta" : 'Rider is on the way';
                $date = $tsTxt !== '' ? "$tsTxt · $msg" : $msg;
            } else {
                $date = $tsTxt !== '' ? $tsTxt : $d['wait'];
            }
        } else {
            $state = 'pending';
            $date  = $d['wait'];
        }

        $items[] = [
            'title' => $d['title'],
            'date'  => $date,
            'state' => $state,
            'icon'  => $d['icon'],
        ];
    }
    return $items;
}

/* ---------- Fetch user's orders & items (no N+1) ---------- */
$orders = [];
try {
    $st = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 100");
    $st->execute([$userId]);
    $orders = $st->fetchAll();
} catch (Throwable $ex) {
    $orders = [];
}

$itemsByOrder = [];
if ($orders && site_has_table($pdo, 'order_items')) {
    $ids = array_map(fn($r) => (int)$r['id'], $orders);
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $ist = $pdo->prepare("
        SELECT oi.*, f.title, f.image_name
        FROM order_items oi
        LEFT JOIN foods f ON f.id = oi.food_id
        WHERE oi.order_id IN ($in)
        ORDER BY oi.order_id DESC
    ");
    $ist->execute($ids);
    foreach ($ist->fetchAll() as $it) {
        $itemsByOrder[(int)$it['order_id']][] = $it;
    }
}

$cntAll       = count($orders);
$cntActive    = count(array_filter($orders, fn($o) => !in_array($o['status'] ?? 'Pending', ['Delivered', 'Cancelled'], true)));
$cntDelivered = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'Delivered'));
$cntCancelled = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'Cancelled'));

site_head('My Orders', 'orders');
?>
<style>
  .oh-wrap{max-width:1040px;margin:0 auto;padding:34px 18px 72px}
  .oh-top{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:22px}
  .oh-top h1{margin:0;font-size:28px;font-weight:800;letter-spacing:-.02em;color:var(--txt,#1f1a17)}
  .oh-top p{margin:4px 0 0;font-size:13.5px;color:var(--mut,#776d65)}
  .oh-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}

  .oh-live-chip{
    display:inline-flex;align-items:center;gap:7px;
    padding:7px 12px;border-radius:999px;
    background:#e7f7ec;color:#15803d;border:1px solid #b5e4c3;
    font-size:12px;font-weight:600;
  }
  .oh-live-dot{
    width:8px;height:8px;border-radius:50%;background:#16a34a;position:relative;flex-shrink:0;
  }
  .oh-live-dot::after{
    content:"";position:absolute;inset:-2px;border-radius:50%;background:#16a34a;opacity:.55;
    animation:ohPing 1.6s cubic-bezier(0,0,.2,1) infinite;
  }

  .oh-refresh{
    display:inline-flex;align-items:center;gap:7px;
    padding:9px 15px;border-radius:999px;
    border:1px solid var(--line,#e8ddd4);background:#fff;color:var(--txt,#221c18);
    font-size:13px;font-weight:600;cursor:pointer;transition:.16s;font-family:inherit;
  }
  .oh-refresh:hover{border-color:var(--o,#ff6a00);color:var(--o2,#ff3d00)}
  .oh-refresh.spinning i{animation:ohSpin .7s linear infinite}
  @keyframes ohSpin{to{transform:rotate(360deg)}}

  /* Filter tabs & search */
  .oh-controls{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:22px}
  .oh-tabs{display:inline-flex;padding:4px;border-radius:12px;background:#f3ede7;border:1px solid var(--line,#e6dcd3);overflow-x:auto;max-width:100%}
  .oh-tabs button{
    border:0;background:transparent;color:#6c625a;font-family:inherit;
    font-size:12.5px;font-weight:600;padding:7px 14px;border-radius:9px;
    cursor:pointer;white-space:nowrap;display:inline-flex;align-items:center;gap:6px;transition:.15s;
  }
  .oh-tabs button:hover{color:#1f1a17}
  .oh-tabs button.on{background:#fff;color:#1f1a17;box-shadow:0 2px 8px rgba(0,0,0,.08)}
  .oh-tab-n{font-size:10.5px;padding:1px 6px;border-radius:999px;background:#ebe2da;color:#6a6058}
  .oh-tabs button.on .oh-tab-n{background:#fff0e5;color:var(--o2,#ff3d00)}

  .oh-search{position:relative;display:flex;align-items:center}
  .oh-search i{position:absolute;left:12px;color:#9a8f86;font-size:13px;pointer-events:none}
  .oh-search input{
    height:38px;width:250px;max-width:100%;padding:0 13px 0 35px;
    border-radius:11px;border:1.5px solid var(--line,#e5dbd2);background:#fff;
    font-family:inherit;font-size:13px;color:var(--txt,#1f1a17);outline:none;transition:.15s;
  }
  .oh-search input:focus{border-color:var(--o,#ff6a00);box-shadow:0 0 0 3px rgba(255,106,0,.12)}

  /* Order accordion card */
  .oh-list{display:flex;flex-direction:column;gap:18px}
  .oh-card{
    background:#fff;border:1px solid var(--line,#e8ddd4);
    border-radius:18px;overflow:hidden;
    box-shadow:0 8px 26px rgba(38,22,10,.05);
    transition:border-color .18s, box-shadow .18s;
  }
  .oh-card:hover{border-color:#ffd0b0}
  .oh-card.open{box-shadow:0 14px 36px rgba(38,22,10,.08)}
  .oh-card.oh-flash-upd{animation:ohCardGlow 1.5s ease-out}
  @keyframes ohCardGlow{
    0%{border-color:#ff6a00;box-shadow:0 0 0 4px rgba(255,106,0,.25), 0 14px 36px rgba(255,106,0,.16)}
    100%{border-color:var(--line,#e8ddd4)}
  }

  .oh-card-hd{
    width:100%;border:0;background:transparent;cursor:pointer;font-family:inherit;text-align:left;
    padding:18px 22px;display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;
  }
  .oh-card-hd:hover{background:#fcf9f6}
  .oh-hd-left{display:flex;align-items:center;gap:12px;flex-wrap:wrap;min-width:0}
  .oh-code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:15px;font-weight:700;color:var(--txt,#1f1a17)}
  .oh-date{font-size:12px;color:var(--mut,#847a71)}
  .oh-hd-right{display:flex;align-items:center;gap:12px;margin-left:auto}
  .oh-total-hd{font-size:16px;font-weight:700;color:var(--o2,#ff3d00)}
  .oh-chev{width:30px;height:30px;border-radius:50%;background:#f5efe9;color:#6e635a;display:inline-flex;align-items:center;justify-content:center;font-size:12px;transition:transform .22s}
  .oh-card.open .oh-chev{transform:rotate(180deg);background:#fff0e5;color:var(--o2,#ff3d00)}

  /* Status & Payment Badges */
  .oh-badge{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:11.5px;font-weight:600;white-space:nowrap}
  .b-pending  {background:#fff0f2;color:#be123c;border:1px dashed #fda4af}
  .b-confirmed{background:#e6f7f5;color:#0f766e;border:1px solid #99e2d8}
  .b-preparing{background:#e8f1ff;color:#1d4ed8;border:1px solid #b8d3fb}
  .b-ready    {background:#f3e8ff;color:#6d28d9;border:1px solid #d8b4fe}
  .b-transit  {background:#fff0e5;color:#c2410c;border:1px solid #fdba8c}
  .b-done     {background:#e7f7ec;color:#15803d;border:1px solid #b5e4c3}
  .b-cancel   {background:#fdeceb;color:#b91c1c;border:1px dashed #f5b5b0}
  .b-gray     {background:#f3ede7;color:#5d544d}

  .oh-pay{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600}
  .p-paid  {background:#e7f7ec;color:#15803d}
  .p-unpaid{background:#fff5e0;color:#b45309}
  .p-bad   {background:#fdeceb;color:#b91c1c}

  /* Expanded split body */
  .oh-body{display:none;border-top:1px solid var(--line,#efe6de);padding:22px;background:#fdfbfa}
  .oh-card.open .oh-body{display:block}
  .oh-grid{display:grid;grid-template-columns:1.18fr 0.92fr;gap:22px;align-items:start}

  .oh-details{display:flex;flex-direction:column;gap:14px}
  .oh-box{background:#fff;border:1px solid var(--line,#ebe2da);border-radius:14px;padding:16px 18px}
  .oh-box h4{margin:0 0 12px;font-size:13.5px;font-weight:700;color:var(--txt,#1f1a17);display:flex;align-items:center;gap:7px}
  .oh-box h4 i{color:var(--o,#ff6a00)}

  .oh-item{display:flex;align-items:center;gap:12px;padding:9px 0;border-bottom:1px dashed #eee5dd}
  .oh-item:last-child{border-bottom:0;padding-bottom:0}
  .oh-item:first-of-type{padding-top:0}
  .oh-thumb{width:46px;height:46px;border-radius:10px;overflow:hidden;flex-shrink:0;background:#fff3e8;display:flex;align-items:center;justify-content:center;font-size:20px}
  .oh-thumb img{width:100%;height:100%;object-fit:cover;display:block}
  .oh-it-info{flex:1;min-width:0}
  .oh-it-info strong{display:block;font-size:13.5px;color:var(--txt,#1f1a17);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .oh-it-info small{font-size:12px;color:var(--mut,#847a71)}
  .oh-it-price{font-size:13.5px;font-weight:700;color:var(--txt,#1f1a17);white-space:nowrap}

  .oh-sums{margin-top:12px;padding-top:12px;border-top:1px solid #eee5dd;display:flex;flex-direction:column;gap:5px;font-size:13px}
  .oh-sums .sr{display:flex;justify-content:space-between;color:#6c625a}
  .oh-sums .sr.disc{color:#15803d;font-weight:600}
  .oh-sums .sr.tot{font-size:15.5px;font-weight:800;color:var(--txt,#1f1a17);padding-top:6px;border-top:1px dashed #e6dcd3;margin-top:3px}
  .oh-sums .sr.tot span:last-child{color:var(--o2,#ff3d00)}

  .oh-meta{display:flex;flex-direction:column;gap:7px;font-size:13px}
  .oh-meta div{display:flex;gap:10px}
  .oh-meta b{min-width:96px;color:var(--mut,#847a71);font-weight:500;flex-shrink:0}
  .oh-meta span{color:var(--txt,#251f1b)}

  /* Right: Vertical Timeline */
  .oh-tl-card{
    background:#fff;border:1px solid var(--line,#ebe2da);border-radius:14px;
    padding:22px 22px 10px;box-shadow:0 2px 10px rgba(0,0,0,.03);
  }
  .oh-tl-title{
    margin:0 0 22px;font-size:18px;font-weight:700;color:var(--txt,#1f1a17);
    display:flex;align-items:center;justify-content:space-between;gap:8px;
  }
  .oh-tl-title small{font-size:11.5px;font-weight:600;color:var(--o2,#ff3d00);background:#fff0e5;padding:3px 9px;border-radius:999px}
  .oh-tl-title small[hidden]{display:none}

  .oh-timeline{list-style:none;margin:0 0 0 15px;padding:0;position:relative}
  .oh-step{position:relative;padding:0 0 26px 34px;opacity:0;transform:translateY(14px)}
  .oh-card.open .oh-step{
    animation:ohStepIn .38s cubic-bezier(.22,.61,.36,1) forwards;
    animation-delay:calc(var(--i, 0) * 80ms);
  }
  .oh-step:not(:last-child)::before{
    content:"";position:absolute;left:0;top:16px;bottom:-16px;width:2px;background:#e9e1d9;
  }
  .oh-step.st-completed:not(:last-child)::before{
    background:linear-gradient(to bottom, var(--o,#ff6a00), var(--o2,#ff3d00));
  }
  .oh-step.st-in-progress:not(:last-child)::before{
    background:linear-gradient(to bottom, rgba(255,106,0,.45), #e9e1d9);
  }
  .oh-step:last-child{padding-bottom:14px}

  .oh-dot{
    position:absolute;left:-16px;top:0;width:34px;height:34px;border-radius:50%;
    display:flex;align-items:center;justify-content:center;font-size:13.5px;
    box-shadow:0 0 0 6px #fff;z-index:2;
  }
  .oh-step.st-completed .oh-dot{background:linear-gradient(135deg, var(--o,#ff7a18), var(--o2,#ff3d00));color:#fff}
  .oh-step.st-in-progress .oh-dot{background:rgba(255,106,0,.16);color:var(--o2,#ff3d00);border:1.5px solid rgba(255,106,0,.38)}
  .oh-step.st-pending .oh-dot{background:#f3ede7;color:#b1a69d}
  .oh-step.st-cancelled .oh-dot{background:#dc2626;color:#fff}

  .oh-ping{
    position:absolute;inset:-1px;border-radius:50%;background:rgba(255,106,0,.42);
    animation:ohPing 1.6s cubic-bezier(0,0,.2,1) infinite;z-index:-1;pointer-events:none;
  }
  @keyframes ohPing{75%,100%{transform:scale(1.65);opacity:0}}
  @keyframes ohStepIn{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}

  .oh-step-content h5{margin:1px 0 2px;font-size:14.5px;font-weight:700;line-height:1.3}
  .oh-step.st-completed .oh-step-content h5{color:var(--o2,#e03e00)}
  .oh-step.st-in-progress .oh-step-content h5{color:var(--o,#ff5500)}
  .oh-step.st-pending .oh-step-content h5{color:#9a8f86;font-weight:600}
  .oh-step.st-cancelled .oh-step-content h5{color:#dc2626}

  .oh-step-content time{display:block;font-size:12.5px;color:#857b72;line-height:1.4}
  .oh-step.st-in-progress .oh-step-content time{color:#2e2620;font-weight:500}
  .oh-step.st-pending .oh-step-content time{color:#a89e95}
  .oh-step.st-cancelled .oh-step-content time{color:#b91c1c}

  /* Empty state */
  .oh-empty{background:#fff;border:1px solid var(--line,#e8ddd4);border-radius:18px;padding:54px 22px;text-align:center}
  .oh-empty .ei{
    width:64px;height:64px;border-radius:50%;margin:0 auto 14px;background:#fff0e5;color:var(--o,#ff6a00);
    display:flex;align-items:center;justify-content:center;font-size:26px;
  }
  .oh-empty h3{margin:0 0 6px;font-size:20px;color:var(--txt,#1f1a17)}
  .oh-empty p{margin:0 0 20px;font-size:13.5px;color:var(--mut,#776d65)}
  .oh-cta{
    display:inline-flex;align-items:center;gap:8px;padding:11px 22px;border-radius:999px;
    background:linear-gradient(135deg,#ff7a18,#ff3d00);color:#fff;font-size:14px;font-weight:600;
    text-decoration:none;box-shadow:0 8px 20px rgba(255,61,0,.25);
  }

  @media (prefers-reduced-motion: reduce){
    .oh-card.open .oh-step{animation:none;opacity:1;transform:none}
    .oh-ping,.oh-live-dot::after{animation:none;display:none}
  }
  @media (max-width: 820px){
    .oh-grid{grid-template-columns:1fr}
    .oh-tl-card{order:-1}
  }
  @media (max-width: 520px){
    .oh-wrap{padding:22px 12px 58px}
    .oh-top h1{font-size:23px}
    .oh-card-hd{padding:15px}
    .oh-body{padding:15px}
    .oh-search,.oh-search input{width:100%}
    .oh-hd-right{width:100%;justify-content:space-between;margin-left:0;padding-top:4px;border-top:1px dashed #eee5dd}
  }
</style>

<main class="oh-wrap">
  <div class="oh-top">
    <div>
      <h1>My Orders</h1>
      <p>Updates automatically when the kitchen confirms, prepares, or delivers your order.</p>
    </div>
    <div class="oh-actions">
      <?php if ($orders): ?>
        <span class="oh-live-chip" id="ohLiveChip">
          <span class="oh-live-dot" aria-hidden="true"></span>
          <span id="ohSyncTxt">Auto-live</span>
        </span>
      <?php endif; ?>
      <button type="button" class="oh-refresh" id="ohRefreshBtn">
        <i class="fa-solid fa-rotate-right"></i> Refresh Now
      </button>
    </div>
  </div>

  <?php if (!$orders): ?>
    <div class="oh-empty">
      <div class="ei"><i class="fa-solid fa-bag-shopping"></i></div>
      <h3>No orders yet</h3>
      <p>When you place an order, its live timeline and tracking history will appear right here.</p>
      <a href="foods.php" class="oh-cta"><i class="fa-solid fa-utensils"></i> Browse Menu</a>
    </div>
  <?php else: ?>

    <div class="oh-controls">
      <div class="oh-tabs" role="tablist" aria-label="Filter orders">
        <button type="button" class="on" data-tab="all">All <span class="oh-tab-n" data-cnt="all"><?= $cntAll ?></span></button>
        <button type="button" data-tab="active">Active <span class="oh-tab-n" data-cnt="active"><?= $cntActive ?></span></button>
        <button type="button" data-tab="delivered">Delivered <span class="oh-tab-n" data-cnt="delivered"><?= $cntDelivered ?></span></button>
        <button type="button" data-tab="cancelled">Cancelled <span class="oh-tab-n" data-cnt="cancelled"><?= $cntCancelled ?></span></button>
      </div>
      <div class="oh-search">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" id="ohSearch" placeholder="Search order ID or dish...">
      </div>
    </div>

    <div class="oh-list" id="ohList">
      <?php foreach ($orders as $idx => $o):
        $oid      = (int)$o['id'];
        $status   = trim((string)($o['status'] ?? 'Pending'));
        if ($status === '') $status = 'Pending';
        $payStat  = trim((string)($o['payment_status'] ?? 'Unpaid'));
        $payMeth  = trim((string)($o['payment_method'] ?? 'COD'));
        $area     = trim((string)($o['delivery_area'] ?? ''));
        $eta      = trim((string)($o['eta_minutes'] ?? ''));
        $discAmt  = (float)($o['discount_amount'] ?? 0);
        $subAmt   = (float)($o['subtotal_amount'] ?? 0);
        $totAmt   = (float)($o['total_price'] ?? 0);
        $items    = $itemsByOrder[$oid] ?? [];
        $timeline = oh_build_timeline($o);

        $catGroup  = ($status === 'Delivered') ? 'delivered' : (($status === 'Cancelled') ? 'cancelled' : 'active');
        $itemNames = implode(' ', array_map(fn($it) => (string)($it['title'] ?? ''), $items));
        $hay       = strtolower(oh_code($oid) . ' ' . $oid . ' ' . $status . ' ' . $area . ' ' . $itemNames);
        $version   = md5($status . '|' . $payStat . '|' . $eta . '|' . json_encode($timeline));
        $isOpen    = ($idx === 0 || ($catGroup === 'active' && $idx < 2));
      ?>
        <article class="oh-card <?= $isOpen ? 'open' : '' ?>"
                 data-oid="<?= $oid ?>"
                 data-code="<?= e(oh_code($oid)) ?>"
                 data-status="<?= e($status) ?>"
                 data-group="<?= e($catGroup) ?>"
                 data-version="<?= e($version) ?>"
                 data-text-base="<?= e(strtolower(oh_code($oid) . ' ' . $oid . ' ' . $area . ' ' . $itemNames)) ?>"
                 data-text="<?= e($hay) ?>">
          <button type="button" class="oh-card-hd" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
            <div class="oh-hd-left">
              <span class="oh-code"><?= oh_code($oid) ?></span>
              <span class="oh-status-slot"><?= oh_status_badge($status) ?></span>
              <span class="oh-date"><?= e(oh_fmt_time($o['created_at'] ?? null)) ?></span>
            </div>
            <div class="oh-hd-right">
              <span class="oh-total-hd"><?= tk($totAmt) ?></span>
              <span class="oh-chev"><i class="fa-solid fa-chevron-down"></i></span>
            </div>
          </button>

          <div class="oh-body">
            <div class="oh-grid">
              <!-- Left column -->
              <div class="oh-details">
                <div class="oh-box">
                  <h4><i class="fa-solid fa-bowl-food"></i> Ordered Items (<?= count($items) ?>)</h4>
                  <?php if (!$items): ?>
                    <p style="margin:0;font-size:13px;color:var(--mut,#847a71)">Item details unavailable for this order.</p>
                  <?php else: ?>
                    <?php foreach ($items as $it):
                      $qty  = (int)($it['quantity'] ?? $it['qty'] ?? 1);
                      $prc  = (float)($it['price'] ?? $it['unit_price'] ?? 0);
                      $line = (float)($it['total'] ?? $it['line_total'] ?? $it['subtotal'] ?? ($prc * $qty));
                      $img  = trim((string)($it['image_name'] ?? ''));
                      $nm   = (string)($it['title'] ?? 'Food item');
                    ?>
                      <div class="oh-item">
                        <div class="oh-thumb">
                          <?php if (has_food_photo($img)): ?>
                            <img src="img/food/<?= e($img) ?>" alt="<?= e($nm) ?>" loading="lazy">
                          <?php else: ?>
                            <span><?= cat_emoji($nm) ?></span>
                          <?php endif; ?>
                        </div>
                        <div class="oh-it-info">
                          <strong><?= e($nm) ?></strong>
                          <small><?= $qty ?> &times; <?= tk($prc) ?></small>
                        </div>
                        <span class="oh-it-price"><?= tk($line) ?></span>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>

                  <div class="oh-sums">
                    <?php if ($discAmt > 0 && $subAmt > 0): ?>
                      <div class="sr"><span>Subtotal</span><span><?= tk($subAmt) ?></span></div>
                    <?php endif; ?>
                    <?php if ($discAmt > 0): ?>
                      <div class="sr disc"><span>Discount Savings</span><span>&minus; <?= tk($discAmt) ?></span></div>
                    <?php endif; ?>
                    <div class="sr tot"><span>Total</span><span><?= tk($totAmt) ?></span></div>
                  </div>
                </div>

                <div class="oh-box">
                  <h4><i class="fa-solid fa-location-dot"></i> Delivery &amp; Payment</h4>
                  <div class="oh-meta">
                    <?php if (!empty($o['full_name'])): ?>
                      <div><b>Recipient</b><span><?= e($o['full_name']) ?></span></div>
                    <?php endif; ?>
                    <?php if (!empty($o['phone'])): ?>
                      <div><b>Phone</b><span><?= e($o['phone']) ?></span></div>
                    <?php endif; ?>
                    <?php if ($area !== ''): ?>
                      <div><b>Area</b><span><?= e($area) ?></span></div>
                    <?php endif; ?>
                    <?php if ($eta !== ''): ?>
                      <div class="oh-eta-row" <?= $catGroup !== 'active' ? 'style="display:none"' : '' ?>>
                        <b>Estimated ETA</b>
                        <span class="oh-eta-val" style="color:var(--o2,#ff3d00);font-weight:600"><?= e($eta) ?></span>
                      </div>
                    <?php endif; ?>
                    <?php if (!empty($o['address'])): ?>
                      <div><b>Address</b><span><?= nl2br(e($o['address'])) ?></span></div>
                    <?php endif; ?>
                    <div>
                      <b>Payment</b>
                      <span><span class="oh-pay-meth"><?= e($payMeth) ?></span> &middot; <span class="oh-pay-slot"><?= oh_pay_badge($payStat) ?></span></span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Right column: Live Vertical Timeline -->
              <aside class="oh-tl-card" aria-label="Order History Timeline">
                <h3 class="oh-tl-title">
                  <span>Order History</span>
                  <small class="oh-live-pill" <?= $catGroup !== 'active' ? 'hidden' : '' ?>>Live</small>
                </h3>
                <ol class="oh-timeline">
                  <?php foreach ($timeline as $si => $step): ?>
                    <li class="oh-step st-<?= e($step['state']) ?>"
                        style="--i:<?= (int)$si ?>"
                        <?= $step['state'] === 'in-progress' ? 'aria-current="step"' : '' ?>>
                      <span class="oh-dot">
                        <?php if ($step['state'] === 'in-progress'): ?>
                          <span class="oh-ping" aria-hidden="true"></span>
                        <?php endif; ?>
                        <i class="fa-solid <?= e($step['icon']) ?>"></i>
                      </span>
                      <div class="oh-step-content">
                        <h5><?= e($step['title']) ?></h5>
                        <time><?= e($step['date']) ?></time>
                      </div>
                    </li>
                  <?php endforeach; ?>
                </ol>
              </aside>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <div class="oh-empty" id="ohNoMatch" style="display:none;margin-top:16px">
      <div class="ei"><i class="fa-solid fa-magnifying-glass"></i></div>
      <h3>No matching orders</h3>
      <p>Try clearing your search or switching to another status tab.</p>
      <button type="button" class="oh-refresh" id="ohReset">Reset filters</button>
    </div>

  <?php endif; ?>
</main>

<script>
(function(){
  // Expand / collapse order cards
  [].slice.call(document.querySelectorAll('.oh-card-hd')).forEach(function(btn){
    btn.addEventListener('click', function(){
      var card = btn.closest('.oh-card');
      if (!card) return;
      var willOpen = !card.classList.contains('open');
      card.classList.toggle('open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });
  });

  // Tabs & Search
  var activeTab = 'all';
  var qInput    = document.getElementById('ohSearch');
  var listEl    = document.getElementById('ohList');
  var cards     = [].slice.call(document.querySelectorAll('#ohList .oh-card'));
  var noMatch   = document.getElementById('ohNoMatch');
  var resetBtn  = document.getElementById('ohReset');
  var syncTxt   = document.getElementById('ohSyncTxt');
  var refBtn    = document.getElementById('ohRefreshBtn');

  function applyFilter(){
    var q = (qInput ? qInput.value : '').trim().toLowerCase();
    var shown = 0;
    cards.forEach(function(c){
      var okTab = (activeTab === 'all') || (c.dataset.group === activeTab);
      var okQ   = !q || (c.dataset.text || '').indexOf(q) !== -1;
      var show  = okTab && okQ;
      c.style.display = show ? '' : 'none';
      if (show) shown++;
    });
    if (noMatch) noMatch.style.display = (shown === 0 && cards.length > 0) ? 'block' : 'none';
  }

  [].slice.call(document.querySelectorAll('.oh-tabs button')).forEach(function(b){
    b.addEventListener('click', function(){
      [].slice.call(document.querySelectorAll('.oh-tabs button')).forEach(function(x){ x.classList.remove('on'); });
      b.classList.add('on');
      activeTab = b.dataset.tab;
      applyFilter();
    });
  });
  if (qInput) qInput.addEventListener('input', applyFilter);
  if (resetBtn) {
    resetBtn.addEventListener('click', function(){
      activeTab = 'all';
      if (qInput) qInput.value = '';
      [].slice.call(document.querySelectorAll('.oh-tabs button')).forEach(function(x){
        x.classList.toggle('on', x.dataset.tab === 'all');
      });
      applyFilter();
    });
  }

  if (!listEl) return;

  /* ---------- Real-time Auto Sync via order_status_api.php ---------- */
  function escHtml(s){
    return String(s == null ? '' : s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
  }

  function statusBadgeHtml(s){
    switch(s){
      case 'Pending':          return '<span class="oh-badge b-pending"><i class="fa-regular fa-clock"></i> Pending</span>';
      case 'Confirmed':        return '<span class="oh-badge b-confirmed"><i class="fa-regular fa-circle-check"></i> Confirmed</span>';
      case 'Preparing':        return '<span class="oh-badge b-preparing"><i class="fa-solid fa-fire-burner"></i> Preparing</span>';
      case 'Ready':            return '<span class="oh-badge b-ready"><i class="fa-solid fa-bag-shopping"></i> Ready</span>';
      case 'Out for Delivery': return '<span class="oh-badge b-transit"><i class="fa-solid fa-motorcycle"></i> Out for Delivery</span>';
      case 'Delivered':        return '<span class="oh-badge b-done"><i class="fa-solid fa-circle-check"></i> Delivered</span>';
      case 'Cancelled':        return '<span class="oh-badge b-cancel"><i class="fa-regular fa-circle-xmark"></i> Cancelled</span>';
      default:                 return '<span class="oh-badge b-gray">' + escHtml(s) + '</span>';
    }
  }

  function payBadgeHtml(p){
    if (p === 'Paid') return '<span class="oh-pay p-paid">Paid</span>';
    if (p === 'Cancelled' || p === 'Failed') return '<span class="oh-pay p-bad">' + escHtml(p) + '</span>';
    return '<span class="oh-pay p-unpaid">' + escHtml(p || 'Unpaid') + '</span>';
  }

  function timelineHtml(steps){
    return steps.map(function(st, i){
      var isProg = (st.state === 'in-progress');
      return '<li class="oh-step st-' + escHtml(st.state) + '" style="--i:' + i + '"'
           + (isProg ? ' aria-current="step"' : '') + '>'
           + '<span class="oh-dot">'
           + (isProg ? '<span class="oh-ping" aria-hidden="true"></span>' : '')
           + '<i class="fa-solid ' + escHtml(st.icon) + '"></i>'
           + '</span>'
           + '<div class="oh-step-content">'
           + '<h5>' + escHtml(st.title) + '</h5>'
           + '<time>' + escHtml(st.date) + '</time>'
           + '</div></li>';
    }).join('');
  }

  var inFlight = false;
  var pollTimer = null;
  var hasActive = <?= $cntActive > 0 ? 'true' : 'false' ?>;

  function scheduleNext(){
    clearTimeout(pollTimer);
    if (document.hidden) return;
    // Fast 4s sync while there are active orders, slower 15s check otherwise
    pollTimer = setTimeout(syncOrders, hasActive ? 4000 : 15000);
  }

  function syncOrders(manual){
    if (inFlight) return;
    inFlight = true;
    if (manual && refBtn) refBtn.classList.add('spinning');

    fetch('order_status_api.php?t=' + Date.now(), { cache: 'no-store' })
      .then(function(r){ return r.ok ? r.json() : null; })
      .then(function(d){
        if (!d || !d.ok) return;

        // Update tab counts
        if (d.counts) {
          ['all','active','delivered','cancelled'].forEach(function(k){
            var el = document.querySelector('[data-cnt="' + k + '"]');
            if (el && typeof d.counts[k] !== 'undefined') el.textContent = d.counts[k];
          });
          hasActive = (d.counts.active > 0);
        }

        // Update individual order cards only when something changed
        var updatedAny = false;
        (d.orders || []).forEach(function(o){
          var card = document.querySelector('.oh-card[data-oid="' + o.id + '"]');
          if (!card) return;
          if (card.dataset.version === o.version) return;

          var prevStatus = card.dataset.status;
          card.dataset.version = o.version;
          card.dataset.status  = o.status;
          card.dataset.group   = o.group;
          card.dataset.text    = (card.dataset.textBase || '') + ' ' + String(o.status).toLowerCase();

          var stSlot = card.querySelector('.oh-status-slot');
          if (stSlot) stSlot.innerHTML = statusBadgeHtml(o.status);

          var paySlot = card.querySelector('.oh-pay-slot');
          if (paySlot) paySlot.innerHTML = payBadgeHtml(o.payment_status);

          var payMeth = card.querySelector('.oh-pay-meth');
          if (payMeth) payMeth.textContent = o.payment_method;

          var etaRow = card.querySelector('.oh-eta-row');
          var etaVal = card.querySelector('.oh-eta-val');
          if (etaRow) etaRow.style.display = o.show_eta ? '' : 'none';
          if (etaVal && o.eta_minutes) etaVal.textContent = o.eta_minutes;

          var livePill = card.querySelector('.oh-live-pill');
          if (livePill) livePill.hidden = (o.group !== 'active');

          var tl = card.querySelector('.oh-timeline');
          if (tl) tl.innerHTML = timelineHtml(o.timeline || []);

          // Brief highlight animation so user notices the live update
          card.classList.remove('oh-flash-upd');
          void card.offsetWidth;
          card.classList.add('oh-flash-upd');

          if (prevStatus !== o.status && typeof toast === 'function') {
            toast('Order ' + o.code + ' updated: ' + o.status);
          }
          updatedAny = true;
        });

        if (updatedAny) applyFilter();
        if (syncTxt && d.server_time) syncTxt.textContent = 'Live · ' + d.server_time;
      })
      .catch(function(){ /* silent retry next cycle */ })
      .finally(function(){
        inFlight = false;
        if (manual && refBtn) refBtn.classList.remove('spinning');
        scheduleNext();
      });
  }

  if (refBtn) {
    refBtn.addEventListener('click', function(){ syncOrders(true); });
  }
  // Instantly sync the moment user switches back from Admin Panel tab!
  document.addEventListener('visibilitychange', function(){
    if (!document.hidden) syncOrders(false);
    else clearTimeout(pollTimer);
  });
  window.addEventListener('focus', function(){ syncOrders(false); });

  scheduleNext();
})();
</script>
<?php site_foot(); ?>