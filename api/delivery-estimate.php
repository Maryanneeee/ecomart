<?php
// api/delivery-estimate.php — Returns delivery estimate as JSON
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

$buyerCity     = trim($_GET['buyer_city']     ?? $_POST['buyer_city']     ?? '');
$buyerCountry  = trim($_GET['buyer_country']  ?? $_POST['buyer_country']  ?? 'KE');
$sellerCity    = trim($_GET['seller_city']    ?? '');
$sellerCountry = trim($_GET['seller_country'] ?? 'KE');

// Cart-wide estimate (used on checkout page)
if (isLoggedIn() && empty($sellerCity)) {
    $db     = getDB();
    $userId = $_SESSION['user_id'];

    // Fetch cart items with price, quantity AND seller region for accurate shipping origin
    $stmt = $db->prepare("
        SELECT p.origin_city, p.origin_country, p.price, ci.quantity,
               u.region AS seller_region
        FROM cart_items ci
        JOIN products p ON ci.product_id = p.id
        JOIN users u    ON p.seller_id   = u.id
        WHERE ci.user_id = ?
    ");
    $stmt->execute([$userId]);
    $items = $stmt->fetchAll();

    // Calculate subtotal
    $subtotal = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $items));

    // Pass buyer country so international orders skip free delivery threshold
    $estimate = getCartDeliveryEstimate($items, $buyerCity, $subtotal, $buyerCountry);

    echo json_encode([
        'success'  => true,
        'estimate' => $estimate,
        'subtotal' => $subtotal,
        'free'     => false, // handled inside getCartDeliveryEstimate
    ]);
    exit;
}

// Single product estimate
$estimate = getDeliveryEstimate($sellerCity, $buyerCity, $sellerCountry);
echo json_encode(['success' => true, 'estimate' => $estimate]);
