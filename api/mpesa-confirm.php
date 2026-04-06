<?php
// api/mpesa-confirm.php — Demo M-Pesa PIN confirmation
// In production this would be replaced by api/mpesa-callback.php
// which Safaricom calls automatically after real PIN entry
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

$body    = json_decode(file_get_contents('php://input'), true) ?? [];
$orderId = (int)($body['order_id'] ?? 0);
$userId  = $_SESSION['user_id'];
$db      = getDB();

// CSRF check
if (!hash_equals($_SESSION['csrf_token'] ?? '', $body['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Security check failed.']);
    exit;
}

// Verify order belongs to this user
$stmt = $db->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ? AND status IN ('pending','confirmed')");
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch();

if (!$order) {
    echo json_encode(['success' => false, 'message' => 'Order not found or already processed.']);
    exit;
}

// ── DEMO: Generate fake payment reference ────────────────────
$method   = $body['method'] ?? 'mpesa';
$prefixes = ['mpesa' => 'RGD', 'airtel' => 'ATL', 'card' => 'VIS', 'paypal' => 'PPL'];
$prefix   = $prefixes[$method] ?? 'RGD';
$mpesaRef = $prefix . strtoupper(substr(md5($orderId . time()), 0, 7));

// ── Mark order as paid/confirmed ─────────────────────────────
$newStatus = $method === 'mpesa' ? 'paid' : 'confirmed';
$db->prepare("
    UPDATE orders SET
        status       = ?,
        mpesa_ref    = ?,
        paid_at      = NOW()
    WHERE id = ?
")->execute([$newStatus, $mpesaRef, $orderId]);

// ── Clear cart ────────────────────────────────────────────────
$db->prepare("DELETE FROM cart_items WHERE user_id = ?")->execute([$userId]);

// ── Track purchase events for AI ─────────────────────────────
$items = $db->prepare("SELECT product_id FROM order_items WHERE order_id = ?");
$items->execute([$orderId]);
foreach ($items->fetchAll() as $item) {
    trackEvent('purchase', $item['product_id']);
}

echo json_encode([
    'success'   => true,
    'mpesa_ref' => $mpesaRef,
    'order_id'  => $orderId,
]);

// ────────────────────────────────────────────────────────────
// REAL MPESA CALLBACK (for production)
// Safaricom calls this URL automatically after PIN entry.
// Set CallBackURL in checkout.php to: APP_URL . '/api/mpesa-callback.php'
//
// api/mpesa-callback.php would look like:
//
// <?php
// $payload = json_decode(file_get_contents('php://input'), true);
// $result  = $payload['Body']['stkCallback'];
// $code    = $result['ResultCode'];
// $ref     = $result['CallbackMetadata']['Item'][1]['Value']; // MpesaReceiptNumber
// $phone   = $result['CallbackMetadata']['Item'][4]['Value']; // PhoneNumber
//
// // Extract order ID from AccountReference
// $accountRef = ...; // parse from metadata
// $orderId    = str_replace('EcoMart-', '', $accountRef);
//
// if ($code === 0) { // 0 = success
//     $db->prepare("UPDATE orders SET status='paid', mpesa_ref=?, paid_at=NOW() WHERE id=?")
//        ->execute([$ref, $orderId]);
//     $db->prepare("DELETE FROM cart_items WHERE user_id=(SELECT user_id FROM orders WHERE id=?)")
//        ->execute([$orderId]);
// } else {
//     $db->prepare("UPDATE orders SET status='failed' WHERE id=?")->execute([$orderId]);
// }
// http_response_code(200); // Always return 200 to Safaricom
// ────────────────────────────────────────────────────────────