<?php
// api/cancel-order.php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
verifyCsrf();

$orderId = (int)($_POST['order_id'] ?? 0);
$userId  = $_SESSION['user_id'];
$db      = getDB();

$stmt = $db->prepare("
    SELECT id FROM orders
    WHERE id = ? AND user_id = ?
    AND status IN ('pending','confirmed')
");
$stmt->execute([$orderId, $userId]);

if ($stmt->fetchColumn()) {
    $db->prepare("UPDATE orders SET status='cancelled' WHERE id=?")->execute([$orderId]);
    flashSuccess('Order #' . str_pad($orderId, 6, '0', STR_PAD_LEFT) . ' has been cancelled.');
} else {
    flashError('Order cannot be cancelled.');
}

redirect('pages/orders.php');
