<?php
// debug-product.php — paste in C:\xampp\htdocs\ecomart\
// Visit: http://localhost/ecomart/debug-product.php
// DELETE this file after debugging!

require_once __DIR__ . '/includes/bootstrap.php';

echo "<h2>EcoMart — Product Save Debug</h2><pre>";

// 1. Check login
echo "1. Logged in: " . (isLoggedIn() ? "YES (user #{$_SESSION['user_id']}, role: {$_SESSION['user_role']})" : "NO — please login first") . "\n";

// 2. Check columns exist
$db = getDB();
echo "\n2. Checking products table columns:\n";
$cols = $db->query("SHOW COLUMNS FROM products")->fetchAll(PDO::FETCH_COLUMN);
$needed = ['proof_status', 'proof_id', 'blockchain_cert', 'eco_score', 'ethical_sourcing', 'is_local'];
foreach ($needed as $col) {
    echo "   " . ($in_array($col, $cols) ?? in_array($col, $cols) ? "✅" : "❌ MISSING") . " $col\n";
}

// 3. Check upload dir
echo "\n3. Upload directory:\n";
$uploadDir = __DIR__ . '/assets/images/uploads/';
echo "   Path: $uploadDir\n";
echo "   Exists: " . (is_dir($uploadDir) ? "YES" : "NO — will be created on first save") . "\n";
echo "   Writable: " . (is_writable(dirname($uploadDir)) ? "YES" : "NO ⚠️") . "\n";

// 4. Test a direct INSERT
echo "\n4. Testing direct product INSERT:\n";
if (isLoggedIn()) {
    try {
        $slug = 'test-product-' . time();
        $stmt = $db->prepare("
            INSERT INTO products (seller_id, category_id, name, slug, price, stock_qty, status, currency)
            VALUES (?, 1, 'Debug Test Product', ?, 100, 10, 'inactive', 'KES')
        ");
        $stmt->execute([$_SESSION['user_id'], $slug]);
        $id = $db->lastInsertId();
        echo "   ✅ INSERT worked! Product ID: $id\n";
        // Clean up
        $db->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
        echo "   ✅ Cleanup done.\n";
    } catch (Exception $e) {
        echo "   ❌ INSERT FAILED: " . $e->getMessage() . "\n";
    }
} else {
    echo "   ⚠️ Skipped — not logged in\n";
}

// 5. Check API URL
echo "\n5. API path check:\n";
echo "   APP_URL is: " . APP_URL . "\n";
echo "   API should be at: " . APP_URL . "/api/product-save.php\n";

// 6. Check CSRF token exists
echo "\n6. CSRF token: " . (isset($_SESSION['csrf_token']) ? "✅ exists" : "❌ missing") . "\n";

// 7. Check categories exist
echo "\n7. Categories in DB:\n";
$cats = $db->query("SELECT id, name FROM categories")->fetchAll();
if (empty($cats)) {
    echo "   ❌ NO CATEGORIES — this will cause validation to fail! Run setup_database.sql again.\n";
} else {
    foreach ($cats as $c) echo "   ✅ #{$c['id']} {$c['name']}\n";
}

echo "</pre>";
echo "<p><a href='" . APP_URL . "/pages/dashboard.php'>← Back to Dashboard</a></p>";
echo "<p style='color:red'><strong>Delete this file after debugging!</strong></p>";
