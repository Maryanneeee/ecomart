<?php
// api/checkout.php — Create order from cart
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Please sign in.']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];

// CSRF check
if (!hash_equals($_SESSION['csrf_token'] ?? '', $body['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security check failed.']);
    exit;
}

$userId  = $_SESSION['user_id'];
$user    = currentUser(); // Added this so we can check the role
$db      = getDB();

// ── NEW: Block Admins & Sellers from checkout API ─────────────
if ($user && in_array($user['role'], ['seller', 'admin'])) {
    http_response_code(403); // Forbidden
    echo json_encode([
        'success' => false,
        'message' => 'Sellers and Admins cannot make purchases. Please use a customer account.'
    ]);
    exit;
}

// ── Validate inputs ───────────────────────────────────────────
$name    = trim($body['delivery_name']    ?? '');
$phone   = trim($body['delivery_phone']   ?? '');
$address = trim($body['delivery_address'] ?? '');
$city    = trim($body['delivery_city']    ?? '');
$notes   = trim($body['delivery_notes']   ?? '');
$method  = in_array($body['payment_method'] ?? '', ['mpesa', 'airtel', 'card', 'paypal', 'cod']) ? $body['payment_method'] : 'mpesa';
$mpesaPhone = trim($body['mpesa_phone']   ?? '');

if (!$name || !$phone || !$address || !$city) {
    echo json_encode(['success' => false, 'message' => 'Please fill in all delivery details.']);
    exit;
}

// ── Fetch cart ────────────────────────────────────────────────
$stmt = $db->prepare("
    SELECT ci.quantity, p.id AS product_id, p.name, p.price,
           p.currency, p.stock_qty, p.seller_id,
           p.origin_city, p.origin_country
    FROM cart_items ci
    JOIN products p ON ci.product_id = p.id
    WHERE ci.user_id = ? AND p.status = 'active'
");
$stmt->execute([$userId]);
$cartItems = $stmt->fetchAll();

if (empty($cartItems)) {
    echo json_encode(['success' => false, 'message' => 'Your cart is empty.']);
    exit;
}

// ── Calculate totals ──────────────────────────────────────────
$subtotal    = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $cartItems));
$deliveryFee = $subtotal > 5000 ? 0 : 200;
$total       = $subtotal + $deliveryFee;

// ── Normalise M-Pesa phone ────────────────────────────────────
if ($method === 'mpesa' && $mpesaPhone) {
    $mpesaPhone = preg_replace('/\D/', '', $mpesaPhone);
    if (str_starts_with($mpesaPhone, '0'))   $mpesaPhone = '254' . substr($mpesaPhone, 1);
    if (str_starts_with($mpesaPhone, '+'))   $mpesaPhone = substr($mpesaPhone, 1);
    if (!str_starts_with($mpesaPhone, '254')) $mpesaPhone = '254' . $mpesaPhone;
}

// ── Create order in DB ────────────────────────────────────────
try {
    $db->beginTransaction();

    $deliveryInfo = json_encode([
        'name'    => $name,
        'phone'   => $phone,
        'address' => $address,
        'city'    => $city,
        'notes'   => $notes,
    ]);

    // Insert order
    $stmt = $db->prepare("
        INSERT INTO orders
            (user_id, status, payment_method, payment_status, subtotal, delivery_fee, total, delivery_city, delivery_address, delivery_estimate_days, notes)
        VALUES (?, 'pending', ?, 'pending', ?, ?, ?, ?, ?, ?, ?)
    ");

    // Calculate delivery estimate
    require_once __DIR__ . '/../includes/delivery.php';
    ob_start(); // catch any accidental output
    $estimate    = getCartDeliveryEstimate($cartItems, $city, $subtotal);
    ob_end_clean(); // discard it
    $estDays     = $estimate['days_max'];
    $deliveryFee = $estimate['fee'];
    $total       = $subtotal + $deliveryFee;

    $stmt->execute([
        $userId,
        $method,
        $subtotal,
        $deliveryFee,
        $total,
        $city,
        $address,
        $estDays,
        $notes
    ]);

    $orderId = (int)$db->lastInsertId();

    // Insert order items
    foreach ($cartItems as $item) {
        $db->prepare("
            INSERT INTO order_items
                (order_id, product_id, quantity, unit_price)
            VALUES (?, ?, ?, ?)
        ")->execute([
            $orderId,
            $item['product_id'],
            $item['quantity'],
            $item['price']
        ]);
    }

    // Confirm immediately for all non-M-Pesa demo methods
    if (in_array($method, ['cod', 'airtel', 'card', 'paypal'])) {
        $db->prepare("UPDATE orders SET status='confirmed' WHERE id=?")->execute([$orderId]);
        $db->prepare("DELETE FROM cart_items WHERE user_id=?")->execute([$userId]);
    }

    $db->commit();


    echo json_encode([
        'success'  => true,
        'order_id' => $orderId,
        'total'    => $total,
        'method'   => $method,
    ]);
} catch (PDOException $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'message' => 'Could not create order: ' . $e->getMessage()]);
}
