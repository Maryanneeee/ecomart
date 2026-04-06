<?php
// api/product-save.php
// Handles: save_product, delete, get (for edit form pre-fill)
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Please sign in.']);
    exit;
}

$userId = $_SESSION['user_id'];
$role   = $_SESSION['user_role'] ?? 'customer';
$db     = getDB();

// ── Upgrade customer to seller on first product save ──────────
if ($role === 'customer') {
    $db->prepare("UPDATE users SET role='seller' WHERE id=?")->execute([$userId]);
    $_SESSION['user_role'] = 'seller';
    $role = 'seller';
}

// ── GET: fetch single product for edit form ───────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';
    $id     = (int)($_GET['id'] ?? 0);

    if ($action === 'get' && $id) {
        $stmt = $db->prepare("SELECT * FROM products WHERE id = ? AND (seller_id = ? OR ? = 'admin')");
        $stmt->execute([$id, $userId, $role]);
        $product = $stmt->fetch();

        if (!$product) {
            echo json_encode(['success' => false, 'message' => 'Product not found.']);
        } else {
            echo json_encode(['success' => true, 'product' => $product]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    }
    exit;
}

// ── POST actions ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// CSRF check
$token = $_POST['csrf_token'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    echo json_encode(['success' => false, 'message' => 'Security check failed. Please refresh and try again.']);
    exit;
}

$action    = $_POST['action'] ?? '';
$productId = (int)($_POST['product_id'] ?? 0);

// ────────────────────────────────────────────────────────────
// ACTION: DELETE
// ────────────────────────────────────────────────────────────
if ($action === 'delete') {
    if (!$productId) {
        echo json_encode(['success' => false, 'message' => 'No product specified.']);
        exit;
    }
    // Verify ownership
    $stmt = $db->prepare("SELECT id FROM products WHERE id = ? AND (seller_id = ? OR ? = 'admin')");
    $stmt->execute([$productId, $userId, $role]);
    if (!$stmt->fetchColumn()) {
        echo json_encode(['success' => false, 'message' => 'Product not found or access denied.']);
        exit;
    }
    $db->prepare("DELETE FROM products WHERE id = ?")->execute([$productId]);
    echo json_encode(['success' => true, 'message' => 'Product deleted.']);
    exit;
}

// ────────────────────────────────────────────────────────────
// ACTION: SAVE / UPDATE
// ────────────────────────────────────────────────────────────
if ($action !== 'save_product') {
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit;
}

// ── Validate inputs ───────────────────────────────────────────
$name           = trim($_POST['name']           ?? '');
$categoryId     = (int)($_POST['category_id']   ?? 0);
$description    = trim($_POST['description']    ?? '');
$price          = (float)($_POST['price']       ?? 0);
$originalPrice  = (float)($_POST['original_price'] ?? 0);
$stockQty       = (int)($_POST['stock_qty']     ?? 0);
$ecoScore       = max(0, min(100, (int)($_POST['eco_score'] ?? 0)));
$ethicalSrc     = isset($_POST['ethical_sourcing']) ? 1 : 0;
$isLocal        = isset($_POST['is_local'])         ? 1 : 0;
$carbon         = !empty($_POST['carbon_footprint']) ? (float)$_POST['carbon_footprint'] : null;
$originCity     = trim($_POST['origin_city']    ?? '');
$originCountry  = strtoupper(trim($_POST['origin_country'] ?? 'KE'));
$status         = in_array($_POST['status'] ?? '', ['active', 'inactive', 'pending']) ? $_POST['status'] : 'active';

if (!$name) {
    echo json_encode(['success' => false, 'message' => 'Product name is required.']);
    exit;
}
if ($price <= 0) {
    echo json_encode(['success' => false, 'message' => 'Price must be greater than 0.']);
    exit;
}
if ($stockQty < 0) {
    echo json_encode(['success' => false, 'message' => 'Stock quantity cannot be negative.']);
    exit;
}
if (!$categoryId) {
    echo json_encode(['success' => false, 'message' => 'Please select a category.']);
    exit;
}

$slug = slugify($name) . '-' . substr(md5($name . $userId . time()), 0, 6);

// ── Handle image uploads ──────────────────────────────────────
$uploadDir  = __DIR__ . '/../assets/images/uploads/';
$newImages  = [];

// Create upload dir if it doesn't exist
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if (!empty($_FILES['images']['name'][0])) {
    foreach ($_FILES['images']['tmp_name'] as $i => $tmpName) {
        if (!$tmpName || $_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) continue;

        $mimeType = mime_content_type($tmpName);
        if (!in_array($mimeType, ALLOWED_TYPES)) continue;
        if ($_FILES['images']['size'][$i] > MAX_UPLOAD_SIZE) continue;

        $ext      = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg'
        };
        $filename = 'product_' . $userId . '_' . time() . '_' . $i . '.' . $ext;
        $dest     = $uploadDir . $filename;

        if (move_uploaded_file($tmpName, $dest)) {
            $newImages[] = $filename;
        }
    }
}

// ── Blockchain cert: generate fingerprint ────────────────────
// We'll generate this after insert so we have the product ID
// For updates, preserve existing cert
$existingCert = null;
if ($productId) {
    $certStmt = $db->prepare("SELECT blockchain_cert FROM products WHERE id = ?");
    $certStmt->execute([$productId]);
    $existingCert = $certStmt->fetchColumn();
}

// ── Insert or Update ──────────────────────────────────────────
try {
    if ($productId) {
        // Verify ownership before update
        $ownerCheck = $db->prepare("SELECT id, images_json FROM products WHERE id = ? AND (seller_id = ? OR ? = 'admin')");
        $ownerCheck->execute([$productId, $userId, $role]);
        $existing = $ownerCheck->fetch();

        if (!$existing) {
            echo json_encode(['success' => false, 'message' => 'Product not found or access denied.']);
            exit;
        }

        // Use keep_images from dashboard to determine which existing images to retain
        $existingImages = json_decode($existing['images_json'] ?? '[]', true) ?: [];
        $keepImagesRaw  = trim($_POST['keep_images'] ?? '');
        if ($keepImagesRaw !== '') {
            // Seller specified exactly which images to keep
            $keepImages = json_decode($keepImagesRaw, true) ?: [];
            // Only keep images that actually exist in the current set (security check)
            $keepImages = array_values(array_intersect($existingImages, $keepImages));
            // Delete removed images from disk
            $removedImages = array_diff($existingImages, $keepImages);
            foreach ($removedImages as $removed) {
                $removedPath = $uploadDir . $removed;
                if (file_exists($removedPath)) @unlink($removedPath);
            }
        } else {
            // No keep_images sent — preserve all existing (add product form, no images managed)
            $keepImages = $existingImages;
        }
        $allImages = array_values(array_merge($keepImages, $newImages));

        $stmt = $db->prepare("
            UPDATE products SET
                name=?, category_id=?, description=?, price=?,
                original_price=?, stock_qty=?, eco_score=?,
                ethical_sourcing=?, is_local=?, carbon_footprint=?,
                origin_city=?, origin_country=?, status=?,
                images_json=?, updated_at=NOW()
            WHERE id = ?
        ");
        $stmt->execute([
            $name,
            $categoryId ?: null,
            $description,
            $price,
            $originalPrice ?: null,
            $stockQty,
            $ecoScore,
            $ethicalSrc,
            $isLocal,
            $carbon,
            $originCity ?: null,
            $originCountry,
            $status,
            json_encode($allImages),
            $productId
        ]);

        echo json_encode([
            'success'    => true,
            'message'    => 'Product updated successfully!',
            'product_id' => $productId
        ]);
    } else {
        // Insert new product
        $stmt = $db->prepare("
            INSERT INTO products
                (seller_id, category_id, name, slug, description, price,
                 original_price, stock_qty, eco_score, ethical_sourcing,
                 is_local, carbon_footprint, origin_city, origin_country,
                 status, images_json, currency)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'KES')
        ");
        $stmt->execute([
            $userId,
            $categoryId ?: null,
            $name,
            $slug,
            $description,
            $price,
            $originalPrice ?: null,
            $stockQty,
            $ecoScore,
            $ethicalSrc,
            $isLocal,
            $carbon,
            $originCity ?: null,
            $originCountry,
            $status,
            json_encode($newImages)
        ]);

        $newId = (int)$db->lastInsertId();

        // Generate and store blockchain certificate
        $cert = hash('sha256', $newId . $userId . $name . date('Y-m-d H:i:s'));
        $db->prepare("UPDATE products SET blockchain_cert = ? WHERE id = ?")->execute([$cert, $newId]);

        // Set proof_status if column exists
        try {
            $db->prepare("UPDATE products SET proof_status = 'none' WHERE id = ?")->execute([$newId]);
        } catch (Exception $e) { /* Column may not exist yet — run setup_verification.sql */
        }

        echo json_encode([
            'success'    => true,
            'message'    => 'Product published successfully!',
            'product_id' => $newId
        ]);
    }
} catch (PDOException $e) {
    // Slug collision — try with more entropy
    if ($e->getCode() === '23000') {
        echo json_encode(['success' => false, 'message' => 'A product with a very similar name already exists. Try adding a unique word.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
}
