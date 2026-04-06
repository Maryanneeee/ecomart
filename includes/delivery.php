<?php
// includes/delivery.php — Delivery estimation engine
// Included once via bootstrap.php

// ── Kenya county/region map ───────────────────────────────────
// Maps cities/towns to their county and region
if (!defined('KENYA_LOCATIONS_DEFINED')) {
    define('KENYA_LOCATIONS_DEFINED', true);
    $_KENYA_LOCATIONS = [
        // Nairobi Region
        'nairobi'       => ['county' => 'Nairobi',     'region' => 'Nairobi'],
        'westlands'     => ['county' => 'Nairobi',     'region' => 'Nairobi'],
        'karen'         => ['county' => 'Nairobi',     'region' => 'Nairobi'],
        'kasarani'      => ['county' => 'Nairobi',     'region' => 'Nairobi'],
        'thika'         => ['county' => 'Kiambu',      'region' => 'Nairobi'],
        'ruiru'         => ['county' => 'Kiambu',      'region' => 'Nairobi'],
        'kiambu'        => ['county' => 'Kiambu',      'region' => 'Nairobi'],
        'limuru'        => ['county' => 'Kiambu',      'region' => 'Nairobi'],
        'machakos'      => ['county' => 'Machakos',    'region' => 'Eastern'],
        'athi river'    => ['county' => 'Machakos',    'region' => 'Eastern'],
        'kitengela'     => ['county' => 'Kajiado',     'region' => 'Nairobi'],
        'ngong'         => ['county' => 'Kajiado',     'region' => 'Nairobi'],

        // Coast Region
        'mombasa'       => ['county' => 'Mombasa',     'region' => 'Coast'],
        'malindi'       => ['county' => 'Kilifi',      'region' => 'Coast'],
        'kilifi'        => ['county' => 'Kilifi',      'region' => 'Coast'],
        'kwale'         => ['county' => 'Kwale',       'region' => 'Coast'],
        'lamu'          => ['county' => 'Lamu',        'region' => 'Coast'],
        'voi'           => ['county' => 'Taita Taveta', 'region' => 'Coast'],

        // Rift Valley Region
        'nakuru'        => ['county' => 'Nakuru',      'region' => 'Rift Valley'],
        'eldoret'       => ['county' => 'Uasin Gishu', 'region' => 'Rift Valley'],
        'kericho'       => ['county' => 'Kericho',     'region' => 'Rift Valley'],
        'naivasha'      => ['county' => 'Nakuru',      'region' => 'Rift Valley'],
        'bomet'         => ['county' => 'Bomet',       'region' => 'Rift Valley'],
        'kabarnet'      => ['county' => 'Baringo',     'region' => 'Rift Valley'],
        'kitale'        => ['county' => 'Trans Nzoia', 'region' => 'Rift Valley'],

        // Western Region
        'kisumu'        => ['county' => 'Kisumu',      'region' => 'Western'],
        'kakamega'      => ['county' => 'Kakamega',    'region' => 'Western'],
        'bungoma'       => ['county' => 'Bungoma',     'region' => 'Western'],
        'busia'         => ['county' => 'Busia',       'region' => 'Western'],
        'siaya'         => ['county' => 'Siaya',       'region' => 'Western'],

        // Central Region
        'nyeri'         => ['county' => 'Nyeri',       'region' => 'Central'],
        'muranga'       => ['county' => 'Murang\'a',   'region' => 'Central'],
        'kirinyaga'     => ['county' => 'Kirinyaga',   'region' => 'Central'],
        'nyandarua'     => ['county' => 'Nyandarua',   'region' => 'Central'],

        // Eastern Region
        'embu'          => ['county' => 'Embu',        'region' => 'Eastern'],
        'meru'          => ['county' => 'Meru',        'region' => 'Eastern'],
        'isiolo'        => ['county' => 'Isiolo',      'region' => 'Eastern'],
        'kitui'         => ['county' => 'Kitui',       'region' => 'Eastern'],

        // North Eastern
        'garissa'       => ['county' => 'Garissa',     'region' => 'North Eastern'],
        'wajir'         => ['county' => 'Wajir',       'region' => 'North Eastern'],
        'mandera'       => ['county' => 'Mandera',     'region' => 'North Eastern'],
    ];
    $GLOBALS['KENYA_LOCATIONS'] = $_KENYA_LOCATIONS;
}

/**
 * Get delivery estimate between seller city and buyer city.
 * Returns: ['days_min', 'days_max', 'fee', 'label', 'tier', 'date_min', 'date_max']
 */
function getDeliveryEstimate(string $sellerCity, string $buyerCity, string $sellerCountry = 'KE', string $buyerCountry = 'KE'): array
{
    // International — either seller or buyer is outside Kenya
    if (strtoupper($sellerCountry) !== 'KE' || strtoupper($buyerCountry) !== 'KE') {
        return [
            'tier'     => 'international',
            'days_min' => 7,
            'days_max' => 14,
            'fee'      => 1500,
            'label'    => '7–14 business days',
            'date_min' => deliveryDate(7),
            'date_max' => deliveryDate(14),
            'icon'     => '✈️',
        ];
    }

    $seller = normaliseCity($sellerCity);
    $buyer  = normaliseCity($buyerCity);

    // Same city
    if ($seller === $buyer && $seller !== '') {
        return [
            'tier'     => 'same_city',
            'days_min' => 0,
            'days_max' => 1,
            'fee'      => 100,
            'label'    => 'Same day – Next day',
            'date_min' => deliveryDate(0),
            'date_max' => deliveryDate(1),
            'icon'     => '⚡',
        ];
    }

    $sellerInfo = ($GLOBALS['KENYA_LOCATIONS'])[$seller] ?? null;
    $buyerInfo  = ($GLOBALS['KENYA_LOCATIONS'])[$buyer]  ?? null;

    // Same county
    if ($sellerInfo && $buyerInfo && $sellerInfo['county'] === $buyerInfo['county']) {
        return [
            'tier'     => 'same_county',
            'days_min' => 1,
            'days_max' => 2,
            'fee'      => 150,
            'label'    => '1–2 business days',
            'date_min' => deliveryDate(1),
            'date_max' => deliveryDate(2),
            'icon'     => '🚴',
        ];
    }

    // Same region
    if ($sellerInfo && $buyerInfo && $sellerInfo['region'] === $buyerInfo['region']) {
        return [
            'tier'     => 'same_region',
            'days_min' => 2,
            'days_max' => 4,
            'fee'      => 250,
            'label'    => '2–4 business days',
            'date_min' => deliveryDate(2),
            'date_max' => deliveryDate(4),
            'icon'     => '🚚',
        ];
    }

    // Different county/region within Kenya
    return [
        'tier'     => 'nationwide',
        'days_min' => 3,
        'days_max' => 6,
        'fee'      => 400,
        'label'    => '3–6 business days',
        'date_min' => deliveryDate(3),
        'date_max' => deliveryDate(6),
        'icon'     => '📦',
    ];
}

/**
 * Calculate estimated delivery date (skipping Sundays)
 */
function deliveryDate(int $businessDays): string
{
    if ($businessDays === 0) return 'Today';
    $date = new DateTime();
    $added = 0;
    while ($added < $businessDays) {
        $date->modify('+1 day');
        if ($date->format('N') != 7) $added++; // Skip Sundays
    }
    return $date->format('D, M j');
}

/**
 * Normalise city string for lookup
 */
function normaliseCity(string $city): string
{
    return strtolower(trim(preg_replace('/\s+/', ' ', $city)));
}

/**
 * Get the highest delivery fee across multiple sellers in cart
 * (buyer pays the highest single fee, not sum of all)
 */
function getCartDeliveryEstimate(array $cartItems, string $buyerCity, float $subtotal = 0, string $buyerCountry = 'KE'): array
{
    if (empty($buyerCity)) {
        return [
            'tier'     => 'unknown',
            'days_min' => 2,
            'days_max' => 6,
            'fee'      => 300,
            'label'    => '2–6 business days',
            'date_min' => deliveryDate(2),
            'date_max' => deliveryDate(6),
            'icon'     => '🚚',
        ];
    }

    $estimates = [];
    foreach ($cartItems as $item) {
        // Prefer seller's region/city over product origin_city for shipping
        // seller_region is a region name (e.g. "Nairobi"), use it as fallback
        $shipFrom = '';
        if (!empty($item['origin_city'])) {
            $shipFrom = $item['origin_city'];
        } elseif (!empty($item['seller_region'])) {
            $shipFrom = $item['seller_region'];
        }
        $estimates[] = getDeliveryEstimate(
            $shipFrom,
            $buyerCity,
            $item['origin_country'] ?? 'KE',
            $buyerCountry
        );
    }

    if (empty($estimates)) return getDeliveryEstimate('', $buyerCity);

    // Use slowest estimate (highest days_max) for the cart
    usort($estimates, fn($a, $b) => $b['days_max'] - $a['days_max']);
    $slowest = $estimates[0];

    // Fee = highest single fee (not cumulative)
    $highestFee = max(array_column($estimates, 'fee'));

    // Free delivery only for domestic Kenya orders above KSh 5,000
    $isInternational = $slowest['tier'] === 'international';
    $slowest['fee'] = (!$isInternational && $subtotal > 5000) ? 0 : $highestFee;
    if ($slowest['fee'] === 0) {
        $slowest['label'] .= ' · Free delivery';
    }

    return $slowest;
}
