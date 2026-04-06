<?php
// api/group-buy.php — Join / leave group buy deals
header('Content-Type: application/json');
error_reporting(0);
require_once __DIR__ . '/../includes/bootstrap.php';

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Please log in to join deals']);
    exit;
}

// Allow maximum 10 requests every 60 seconds per user
rateLimitAPI(10, 60);

$db     = getDB();
$userId = $_SESSION['user_id'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? '';
$dealId = (int)($input['deal_id'] ?? 0);

if (!$dealId) {
    echo json_encode(['success' => false, 'message' => 'Invalid deal']);
    exit;
}

// Fetch the deal (using min_buyers AS target_buyers)
$stmt = $db->prepare("SELECT *, min_buyers AS target_buyers, expires_at AS deadline, discount_price AS deal_price FROM group_buys WHERE id = ? AND status = 'open'");
$stmt->execute([$dealId]);
$deal = $stmt->fetch();

if (!$deal && $action === 'join') {
    echo json_encode(['success' => false, 'message' => 'Deal not found or no longer active']);
    exit;
}

// ── JOIN ────────────────────────────────────────────────────────
if ($action === 'join') {
    // Check deadline
    if (strtotime($deal['expires_at']) < time()) {
        echo json_encode(['success' => false, 'message' => 'This deal has expired']);
        exit;
    }

    // Check already joined
    $check = $db->prepare("SELECT id FROM group_buy_participants WHERE group_buy_id = ? AND user_id = ?");
    $check->execute([$dealId, $userId]);
    if ($check->fetch()) {
        echo json_encode(['success' => true, 'message' => 'Already joined', 'already_joined' => true]);
        exit;
    }

    // Add participant — NO cart changes, just record participation
    $db->prepare("
        INSERT INTO group_buy_participants (group_buy_id, user_id, joined_at)
        VALUES (?, ?, NOW())
    ")->execute([$dealId, $userId]);

    // Increment buyer count
    $db->prepare("
        UPDATE group_buys SET current_buyers = current_buyers + 1 WHERE id = ?
    ")->execute([$dealId]);

    // Check if target reached — mark as fulfilled
    // FIX: Removed the crashing line and used the correct 'min_buyers' column name
    $fresh = $db->prepare("SELECT current_buyers, min_buyers AS target_buyers FROM group_buys WHERE id = ?");
    $fresh->execute([$dealId]);
    $row = $fresh->fetch();

    if ($row && $row['current_buyers'] >= $row['target_buyers']) {
        $db->prepare("UPDATE group_buys SET status = 'fulfilled' WHERE id = ?")->execute([$dealId]);
    }

    echo json_encode([
        'success'         => true,
        'message'         => 'Successfully joined the group buy!',
        'current_buyers'  => (int)($row['current_buyers'] ?? $deal['current_buyers'] + 1),
        'target_buyers'   => (int)$deal['target_buyers'],
    ]);
    exit;
}

// ── LEAVE ───────────────────────────────────────────────────────
if ($action === 'leave') {
    $del = $db->prepare("DELETE FROM group_buy_participants WHERE group_buy_id = ? AND user_id = ?");
    $del->execute([$dealId, $userId]);

    if ($del->rowCount() > 0) {
        $db->prepare("
            UPDATE group_buys SET current_buyers = GREATEST(0, current_buyers - 1) WHERE id = ?
        ")->execute([$dealId]);

        // FIX: Changed 'active' to 'open' so it reappears correctly on the frontend
        $db->prepare("
            UPDATE group_buys SET status = 'open'
            WHERE id = ? AND status = 'fulfilled'
        ")->execute([$dealId]);
    }

    echo json_encode(['success' => true, 'message' => 'Left the group buy']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action']);
