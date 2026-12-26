<?php
date_default_timezone_set('Asia/Dhaka');

const FO_ORDER_STATUSES = [
    'Confirmed',
    'Preparing',
    'Ready',
    'Out for Delivery',
    'Delivered',
    'Cancelled',
];

function fo_delivery_areas(): array {
    return [
        'Motijheel'                   => ['min' => 15, 'max' => 25],
        'Paltan / Kakrail'            => ['min' => 20, 'max' => 30],
        'Shantinagar / Malibagh'      => ['min' => 25, 'max' => 35],
        'Ramna / Shahbagh'            => ['min' => 25, 'max' => 35],
        'Khilgaon / Basabo'           => ['min' => 25, 'max' => 40],
        'Old Dhaka (Wari / Gandaria)' => ['min' => 25, 'max' => 40],
        'Farmgate / Karwan Bazar'     => ['min' => 30, 'max' => 45],
        'Dhanmondi'                   => ['min' => 35, 'max' => 50],
        'Badda / Rampura'             => ['min' => 35, 'max' => 50],
        'Mohammadpur'                 => ['min' => 40, 'max' => 55],
        'Gulshan / Banani'            => ['min' => 40, 'max' => 60],
        'Mirpur'                      => ['min' => 45, 'max' => 65],
        'Uttara'                      => ['min' => 55, 'max' => 75],
        'Savar'                       => ['min' => 60, 'max' => 85],
        'Narayanganj'                 => ['min' => 60, 'max' => 85],
        'Other Dhaka Area'            => ['min' => 120, 'max' => 180],
    ];
}

function fo_area_eta(string $area): array {
    $areas = fo_delivery_areas();
    if (isset($areas[$area])) {
        return $areas[$area];
    }
    return ['min' => 35, 'max' => 50];
}

function fo_track_steps(): array {
    return [
        'Confirmed' => [
            'label' => 'Order Confirmed',
            'icon'  => 'fa-circle-check',
            'desc'  => 'Order received and confirmed.',
        ],
        'Preparing' => [
            'label' => 'Preparing',
            'icon'  => 'fa-fire-burner',
            'desc'  => 'Chef is cooking your food fresh.',
        ],
        'Ready' => [
            'label' => 'Ready',
            'icon'  => 'fa-bag-shopping',
            'desc'  => 'Packed and ready for rider pickup.',
        ],
        'Out for Delivery' => [
            'label' => 'Out for Delivery',
            'icon'  => 'fa-motorcycle',
            'desc'  => 'Rider is on the way to your address.',
        ],
        'Delivered' => [
            'label' => 'Delivered',
            'icon'  => 'fa-house-circle-check',
            'desc'  => 'Order delivered. Enjoy your meal!',
        ],
    ];
}

function fo_status_index(string $status): int {
    if ($status === 'Cancelled') return -1;
    if ($status === 'Pending' || $status === '') return 0; // treat legacy Pending as step 0
    $keys = array_keys(fo_track_steps());
    $idx = array_search($status, $keys, true);
    return $idx === false ? 0 : (int)$idx;
}

function fo_status_badge(string $status): string {
    $map = [
        'Pending'          => ['#fff4e5', '#b45309'],
        'Confirmed'        => ['#e7f7ec', '#146c36'],
        'Preparing'        => ['#e8f1ff', '#1d4ed8'],
        'Ready'            => ['#f3e8ff', '#6d28d9'],
        'Out for Delivery' => ['#fff1e8', '#ff3d00'],
        'Delivered'        => ['#dcfce7', '#15803d'],
        'Cancelled'        => ['#fdeceb', '#b91c1c'],
        'Paid'             => ['#dcfce7', '#15803d'],
        'Unpaid'           => ['#fff4e5', '#b45309'],
        'Failed'           => ['#fdeceb', '#b91c1c'],
    ];
    [$bg, $fg] = $map[$status] ?? ['#f3f4f6', '#374151'];
    return '<span style="display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600;background:' . $bg . ';color:' . $fg . ';white-space:nowrap">' . e($status) . '</span>';
}

function fo_eta_display(array $order): array {
    $status = $order['status'] ?? 'Confirmed';
    $area   = trim((string)($order['delivery_area'] ?? ''));
    $eta    = fo_area_eta($area);

    if ($status === 'Cancelled') {
        return ['headline' => 'Order Cancelled', 'sub' => 'This order was cancelled.'];
    }
    if ($status === 'Delivered') {
        $when = !empty($order['delivered_at']) ? date('d M Y, g:i A', strtotime($order['delivered_at'])) : 'Completed';
        return ['headline' => 'Delivered', 'sub' => $when];
    }

    $createdTs = !empty($order['created_at']) ? strtotime($order['created_at']) : time();
    $estStart  = $createdTs + ($eta['min'] * 60);
    $estEnd    = $createdTs + ($eta['max'] * 60);
    $window    = date('g:i A', $estStart) . ' – ' . date('g:i A', $estEnd);

    $remMin = (int)ceil(($estStart - time()) / 60);
    $remMax = (int)ceil(($estEnd - time()) / 60);

    if ($remMax <= 5) {
        $remText = 'Arriving very soon (approx. 5–10 min)';
    } else {
        $lo = max(5, $remMin);
        $hi = max($lo + 5, $remMax);
        $remText = $lo . '–' . $hi . ' min';
    }

    if ($status === 'Out for Delivery') {
        return [
            'headline' => 'Rider on the way · ' . $remText,
            'sub'      => ($area ? $area . ' · ' : '') . 'Estimated arrival: ' . $window,
        ];
    }
    if ($status === 'Ready') {
        return [
            'headline' => 'Ready for pickup · ' . $remText,
            'sub'      => ($area ? $area . ' · ' : '') . 'Estimated arrival: ' . $window,
        ];
    }
    return [
        'headline' => $remText,
        'sub'      => ($area ? 'To ' . $area . ' · ' : '') . 'Estimated arrival: ' . $window,
    ];
}