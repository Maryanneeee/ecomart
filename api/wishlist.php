<?php
// api/wishlist.php — Toggle wishlist items
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'redirect' => url('pages/login.php')]);
    exit;
}

$body      = json_decode(file_get_contents('php://input'), true) ?? [];
$productId = (int)($body['product_id'] ?? 0);
$userId    = $_SESSION['user_id'];
$db        = getDB();

// Check if already wishlisted
$stmt = $db->prepare('SELECT id FROM wishlists WHERE user_id = ? AND product_id = ?');
$stmt->execute([$userId, $productId]);
$existing = $stmt->fetchColumn();

if ($existing) {
    // Remove
    $stmt = $db->prepare('DELETE FROM wishlists WHERE user_id = ? AND product_id = ?');
    $stmt->execute([$userId, $productId]);
    echo json_encode(['success' => true, 'wishlisted' => false]);
} else {
    // Add
    $stmt = $db->prepare('INSERT IGNORE INTO wishlists (user_id, product_id) VALUES (?, ?)');
    $stmt->execute([$userId, $productId]);
    trackEvent('wishlist', $productId);
    echo json_encode(['success' => true, 'wishlisted' => true]);
}
