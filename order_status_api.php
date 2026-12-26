<?php
date_default_timezone_set('Asia/Dhaka');
require __DIR__ . '/site_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'msg' => 'Unauthorized']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
rate_limit('order-status', (string)$userId, 200, 60);
session_write_close(); // release session lock so other tabs stay fast

function api_oh_code(int $id): string {
    return 'FO-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

function api_oh_fmt_time(?string $ts, string $fallback = ''): string {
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

function api_oh_timeline(array $o): array {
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
                'date'  => api_oh_fmt_time($createdAt, 'Recorded'),
                'state' => 'completed',
                'icon'  => 'fa-clipboard-check',
            ],
            [
                'title' => 'Order Cancelled',
                'date'  => api_oh_fmt_time($updatedAt, 'This order was cancelled'),
                'state' => 'cancelled',
                'icon'  => 'fa-xmark',
            ],
        ];
    }

    $defs = [
        [
            'title' => 'Order Placed',
            'icon'  => 'fa-clipboard-check',
            'ts'    => $createdAt,
            'wait'  => 'Pending',
        ],
        [
            'title' => 'Order Confirmed',
            'icon'  => 'fa-check-double',
            'ts'    => $confirmedAt,
            'wait'  => 'Awaiting confirmation',
        ],
        [
            'title' => 'Preparing Food',
            'icon'  => 'fa-fire-burner',
            'ts'    => $preparingAt,
            'wait'  => 'Up next',
        ],
        [
            'title' => 'Ready for Pickup',
            'icon'  => 'fa-bag-shopping',
            'ts'    => $readyAt,
            'wait'  => 'Upcoming',
        ],
        [
            'title' => 'Out for Delivery',
            'icon'  => 'fa-motorcycle',
            'ts'    => $dispatchAt,
            'wait'  => 'Upcoming',
        ],
        [
            'title' => 'Delivered',
            'icon'  => 'fa-house-circle-check',
            'ts'    => $deliveredAt,
            'wait'  => $eta !== '' ? "Est. $eta" : 'Expected soon',
        ],
    ];

    // Confirming or marking Ready completes that stage immediately so admin clicks are unmistakable
    $stageMap = [
        'Pending'          => 1, // Placed done, Confirmed pulsing
        'Confirmed'        => 2, // Confirmed done, Preparing pulsing
        'Preparing'        => 2, // Confirmed done, Preparing pulsing (cooking)
        'Ready'            => 4, // Ready done, Out for Delivery pulsing (waiting for rider)
        'Out for Delivery' => 4, // Ready done, Out for Delivery pulsing (on the way)
        'Delivered'        => 6, // All 6 done
    ];
    $activeIdx = $stageMap[$status] ?? 1;

    $items = [];
    foreach ($defs as $i => $d) {
        if ($status === 'Delivered' || $i < $activeIdx) {
            $state = 'completed';
            if ($i === 0) {
                $date = api_oh_fmt_time($d['ts'], 'Order received');
            } elseif ($status === 'Delivered' && $i === 5) {
                $date = api_oh_fmt_time($d['ts'], 'Delivered to your door');
            } else {
                $date = api_oh_fmt_time($d['ts'], 'Completed');
            }
        } elseif ($i === $activeIdx) {
            $state = 'in-progress';
            $tsTxt = api_oh_fmt_time($d['ts']);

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

try {
    $st = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 100");
    $st->execute([$userId]);
    $rows = $st->fetchAll();

    $orders = [];
    $counts = ['all' => 0, 'active' => 0, 'delivered' => 0, 'cancelled' => 0];

    foreach ($rows as $o) {
        $oid     = (int)$o['id'];
        $status  = trim((string)($o['status'] ?? 'Pending'));
        if ($status === '') $status = 'Pending';
        $payStat = trim((string)($o['payment_status'] ?? 'Unpaid'));
        $payMeth = trim((string)($o['payment_method'] ?? 'COD'));
        $eta     = trim((string)($o['eta_minutes'] ?? ''));

        $group = ($status === 'Delivered') ? 'delivered' : (($status === 'Cancelled') ? 'cancelled' : 'active');
        $counts['all']++;
        $counts[$group]++;

        $timeline = api_oh_timeline($o);
        $version  = md5($status . '|' . $payStat . '|' . $eta . '|' . json_encode($timeline));

        $orders[] = [
            'id'             => $oid,
            'code'           => api_oh_code($oid),
            'status'         => $status,
            'group'          => $group,
            'payment_status' => $payStat !== '' ? $payStat : 'Unpaid',
            'payment_method' => $payMeth !== '' ? $payMeth : 'COD',
            'eta_minutes'    => $eta,
            'show_eta'       => ($eta !== '' && $group === 'active'),
            'version'        => $version,
            'timeline'       => $timeline,
        ];
    }

    echo json_encode([
        'ok'          => true,
        'server_time' => date('g:i:s A'),
        'counts'      => $counts,
        'orders'      => $orders,
    ]);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'Failed to load order status']);
}