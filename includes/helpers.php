<?php
// includes/helpers.php
// General-purpose utility functions

/**
 * Limit API requests to prevent spam/DDoS.
 * Usage: rateLimitAPI(60, 60); // Max 60 requests per 60 seconds
 */
function rateLimitAPI($maxRequests = 30, $timeWindowSeconds = 60)
{
    $now = time();
    $sessionKey = 'api_request_history';

    if (!isset($_SESSION[$sessionKey])) {
        $_SESSION[$sessionKey] = [];
    }

    // Remove timestamps that are older than our time window
    $_SESSION[$sessionKey] = array_filter($_SESSION[$sessionKey], function ($timestamp) use ($now, $timeWindowSeconds) {
        return ($now - $timestamp) < $timeWindowSeconds;
    });

    // Check if the user has exceeded the limit
    if (count($_SESSION[$sessionKey]) >= $maxRequests) {
        http_response_code(429); // 429 Too Many Requests
        echo json_encode([
            'success' => false,
            'message' => 'Too many requests. Please wait a moment before trying again.'
        ]);
        exit;
    }

    // Log the current request
    $_SESSION[$sessionKey][] = $now;
}

// ── Output Sanitization ───────────────────────────────────────

function e(?string $str): string
{
    // Always use this when echoing user-supplied data in HTML
    return htmlspecialchars($str ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// ── URL & Slug Helpers ────────────────────────────────────────

function url(string $path = ''): string
{
    if ($path === '') return APP_URL . '/index.php';
    return APP_URL . '/' . ltrim($path, '/');
}

function redirect(string $path = '', bool $absolute = false): void
{
    $url = $absolute ? $path : url($path);
    header('Location: ' . $url);
    exit;
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    $text = preg_replace('/[\s-]+/', '-', $text);
    return trim($text, '-');
}

// ── Currency & Number Helpers ─────────────────────────────────

function formatPrice(float $amount, string $currency = DEFAULT_CURRENCY): string
{
    $symbol = match ($currency) {
        'KES' => 'KSh',
        'NGN' => '₦',
        'GHS' => 'GH₵',
        'USD' => '$',
        'EUR' => '€',
        default => $currency,
    };
    return $symbol . ' ' . number_format($amount, 2);
}

// ── Product Helpers ───────────────────────────────────────────

function getProductImage(array $product, int $index = 0): string
{
    $images = is_string($product['images_json'])
        ? json_decode($product['images_json'], true)
        : ($product['images_json'] ?? []);
    if (!empty($images[$index])) {
        return UPLOAD_URL . $images[$index];
    }
    return APP_URL . '/assets/images/placeholder.png';
}

function ecoScoreLabel(int $score): array
{
    return match (true) {
        $score >= 80 => ['label' => 'Excellent',  'color' => '#2E7D32', 'bg' => '#E8F5E9'],
        $score >= 60 => ['label' => 'Good',        'color' => '#558B2F', 'bg' => '#F1F8E9'],
        $score >= 40 => ['label' => 'Fair',        'color' => '#F57F17', 'bg' => '#FFFDE7'],
        $score >= 20 => ['label' => 'Low',         'color' => '#E65100', 'bg' => '#FFF3E0'],
        default      => ['label' => 'Not Rated',   'color' => '#757575', 'bg' => '#F5F5F5'],
    };
}

function truncate(string $text, int $length = 100): string
{
    if (mb_strlen($text) <= $length) return $text;
    return mb_substr($text, 0, $length) . '…';
}

// ── Pagination ────────────────────────────────────────────────

function paginate(int $total, int $perPage, int $currentPage): array
{
    $totalPages = (int) ceil($total / $perPage);
    $offset     = ($currentPage - 1) * $perPage;
    return [
        'total'       => $total,
        'per_page'    => $perPage,
        'current'     => $currentPage,
        'total_pages' => $totalPages,
        'offset'      => $offset,
        'has_prev'    => $currentPage > 1,
        'has_next'    => $currentPage < $totalPages,
    ];
}

// ── Trust Badge Helpers ───────────────────────────────────────

function proofStatusBadge(string $status): string
{
    return match ($status) {
        'verified'   => '<span class="trust-pill trust-pill--verified">✅ AI Proof Verified</span>',
        'suspicious' => '<span class="trust-pill trust-pill--suspicious">⚠️ Proof Flagged</span>',
        'pending'    => '<span class="trust-pill trust-pill--pending">🔍 Proof Under Review</span>',
        default      => '',
    };
}

function sellerVerifiedBadge(bool $isVerified): string
{
    if (!$isVerified) return '';
    return '<span class="trust-pill trust-pill--seller">🔵 Verified Seller</span>';
}

// ── AI User Event Tracker ─────────────────────────────────────

function trackEvent(string $eventType, ?int $productId = null, array $metadata = []): void
{
    if (!isLoggedIn()) return;
    try {
        $db   = getDB();
        $stmt = $db->prepare('
            INSERT INTO user_events (user_id, product_id, event_type, session_id, metadata)
            VALUES (?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $_SESSION['user_id'],
            $productId,
            $eventType,
            session_id(),
            json_encode($metadata)
        ]);
    } catch (Exception $e) {
        // Silently fail — tracking should never break the app
    }
}

// ── Flash Message HTML Renderer ───────────────────────────────

function renderFlash(): string
{
    $flashes = getFlash();
    if (empty($flashes)) return '';

    $html = '';
    foreach ($flashes as $flash) {
        $type  = e($flash['type']);
        $msg   = e($flash['message']);
        $icons = ['success' => '✅', 'error' => '❌', 'info' => 'ℹ️'];
        $icon  = $icons[$flash['type']] ?? 'ℹ️';

        $html .= "<div class='flash flash--{$type}' role='alert'>
                    <span>{$icon} {$msg}</span>
                    <button onclick='this.parentElement.remove()' aria-label='Close'>×</button>
                  </div>\n";
    }
    return $html;
}

// ── Eco Metrics Calculator (Smart Simulation) ─────────────────

/**
 * Calculates authentic-looking Eco Metrics without relying on external APIs.
 * Perfect for a controlled academic demo environment.
 * * @param float  $weightKg    The weight of the product in KG
 * @param string $material    The primary material (e.g., 'cotton', 'plastic', 'wood')
 * @param int    $distanceKm  Distance from manufacturer to warehouse
 * @param bool   $isLocal     Boolean flag from your database
 * @param bool   $isEthical   Boolean flag for mock certifications
 * @return array ['carbon_footprint' => float, 'eco_score' => int]
 */
function calculateEcoMetrics(float $weightKg, string $material, int $distanceKm, bool $isLocal, bool $isEthical): array
{

    // 1. STANDARD EMISSION FACTORS (kg CO2 per 1kg of material)
    $materialFactors = [
        'cotton'    => 2.1,  // Natural, but water-intensive
        'plastic'   => 6.0,  // High carbon output
        'wood'      => 0.5,  // Very low, stores carbon
        'metal'     => 4.5,  // High energy to smelt
        'recycled'  => 1.2,  // Excellent!
        'default'   => 3.0   // Average fallback
    ];

    $matFactor = $materialFactors[strtolower($material)] ?? $materialFactors['default'];

    // Freight transport average: 0.1 kg CO2 per Tonne per Km
    // Formula: (Weight in Tonnes) * Distance * Transport Factor
    $transportEmissions = ($weightKg / 1000) * $distanceKm * 0.1;

    // Manufacturing emissions
    $manufacturingEmissions = $weightKg * $matFactor;

    // TOTAL CARBON FOOTPRINT
    $carbonFootprint = round($manufacturingEmissions + $transportEmissions, 2);

    // 2. ECO SCORE CALCULATION (0-100)
    // Start with a perfect score and deduct based on carbon output
    $ecoScore = 100;
    $ecoScore -= ($carbonFootprint * 1.5);

    // Add points back for good behavior
    if ($isLocal) {
        $ecoScore += 15;
    }
    if ($isEthical) {
        $ecoScore += 20;
    }

    // CRITICAL FIX: Cap at 100 BEFORE applying harsh material penalties
    $ecoScore = min(100, $ecoScore);

    // Apply strict material penalties that CANNOT be recovered
    if (strtolower($material) === 'plastic') {
        $ecoScore -= 25; // Plastics will now max out at 75
    } elseif (strtolower($material) === 'metal') {
        $ecoScore -= 15; // Metals will now max out at 85
    }

    // Ensure score stays strictly between 0 and 100
    $ecoScore = max(0, (int)$ecoScore);

    return [
        'carbon_footprint' => $carbonFootprint,
        'eco_score' => $ecoScore
    ];
}
