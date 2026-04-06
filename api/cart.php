<?php
// api/cart.php — JSON API for cart operations
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Please sign in to use the cart.', 'redirect' => url('pages/login.php')]);
    exit;
}

// --- NEW: SECURITY BLOCK TO PREVENT SELLER/ADMIN PURCHASES ---
$user = currentUser();
if ($user && in_array($user['role'], ['seller', 'admin'])) {
    echo json_encode(['success' => false, 'message' => 'Sellers and Admins cannot make purchases.']);
    exit;
}
// -------------------------------------------------------------

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $body['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';
$userId = $_SESSION['user_id'];
$db     = getDB();

switch ($action) {

    case 'add':
        $productId = (int)($body['product_id'] ?? 0);
        $qty       = max(1, (int)($body['quantity'] ?? 1));

        // Verify product exists and is active
        $stmt = $db->prepare("SELECT id, stock_qty FROM products WHERE id = ? AND status = 'active'");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if (!$product) {
            echo json_encode(['success' => false, 'message' => 'Product not available.']);
            exit;
        }

        // Insert or increment
        $stmt = $db->prepare('
            INSERT INTO cart_items (user_id, product_id, quantity)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)
        ');
        $stmt->execute([$userId, $productId, $qty]);

        // Track event for AI recommendations
        trackEvent('cart', $productId);

        echo json_encode(['success' => true, 'cart_count' => cartCount()]);
        break;

    case 'remove':
        $productId = (int)($body['product_id'] ?? 0);
        $stmt = $db->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$userId, $productId]);
        echo json_encode(['success' => true, 'cart_count' => cartCount()]);
        break;

    case 'update':
        $productId = (int)($body['product_id'] ?? 0);
        $qty       = (int)($body['quantity'] ?? 1);

        if ($qty <= 0) {
            $stmt = $db->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_id = ?');
            $stmt->execute([$userId, $productId]);
        } else {
            $stmt = $db->prepare('UPDATE cart_items SET quantity = ? WHERE user_id = ? AND product_id = ?');
            $stmt->execute([$qty, $userId, $productId]);
        }
        echo json_encode(['success' => true, 'cart_count' => cartCount()]);
        break;

    case 'count':
        echo json_encode(['success' => true, 'cart_count' => cartCount()]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
