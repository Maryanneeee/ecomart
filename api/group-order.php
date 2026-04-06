<?php
// api/group-order.php — Create, join, manage group orders
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

$db     = getDB();
$userId = $_SESSION['user_id'] ?? null;
$data   = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $data['action'] ?? $_GET['action'] ?? '';

function generateInviteCode(): string
{
    return strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 8));
}

switch ($action) {

    // ── Create a new group order ──────────────────────────────
    case 'create':
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Please sign in.', 'redirect' => url('pages/login.php')]);
            exit;
        }

        $title        = trim($data['title'] ?? 'Group Order');
        $hasDeadline  = !empty($data['has_deadline']);
        $deadlineAt   = $hasDeadline ? ($data['deadline_at'] ?? null) : null;
        $reminderType = $data['reminder_type'] ?? null;
        $paymentType  = in_array($data['payment_type'] ?? '', ['organiser', 'individual']) ? $data['payment_type'] : 'individual';
        $orgLimit     = ($paymentType === 'organiser') ? (float)($data['organiser_limit'] ?? 0) : null;
        $maxMembers   = max(2, min(50, (int)($data['max_members'] ?? 20)));

        // Generate unique invite code
        do {
            $code = generateInviteCode();
            $exists = $db->prepare("SELECT id FROM group_orders WHERE invite_code = ?");
            $exists->execute([$code]);
        } while ($exists->fetch());

        $db->prepare("
            INSERT INTO group_orders (organiser_id, title, invite_code, has_deadline, deadline_at,
                                      reminder_type, payment_type, organiser_limit, max_members, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'open')
        ")->execute([
            $userId,
            $title ?: 'Group Order',
            $code,
            $hasDeadline ? 1 : 0,
            $deadlineAt,
            $reminderType,
            $paymentType,
            $orgLimit,
            $maxMembers
        ]);

        $goId = (int)$db->lastInsertId();

        // Auto-add organiser as first member
        $db->prepare("INSERT INTO group_order_members (group_order_id, user_id) VALUES (?, ?)")->execute([$goId, $userId]);

        echo json_encode([
            'success'     => true,
            'message'     => '🎉 Group order created!',
            'id'          => $goId,
            'invite_code' => $code,
            'redirect'    => url("pages/group-order.php?code={$code}"),
        ]);
        break;

    // ── Join via invite code ──────────────────────────────────
    case 'join':
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Please sign in to join.', 'redirect' => url('pages/login.php')]);
            exit;
        }

        $code = strtoupper(trim($data['code'] ?? ''));
        if (!$code) {
            echo json_encode(['success' => false, 'message' => 'Invalid invite code.']);
            exit;
        }

        $go = $db->prepare("SELECT * FROM group_orders WHERE invite_code = ? AND status = 'open'");
        $go->execute([$code]);
        $go = $go->fetch();
        if (!$go) {
            echo json_encode(['success' => false, 'message' => 'Group order not found or already closed.']);
            exit;
        }

        // Check member count
        $memberCount = $db->prepare("SELECT COUNT(*) FROM group_order_members WHERE group_order_id = ?");
        $memberCount->execute([$go['id']]);
        if ((int)$memberCount->fetchColumn() >= $go['max_members']) {
            echo json_encode(['success' => false, 'message' => 'This group order is full.']);
            exit;
        }

        // Check already member
        $already = $db->prepare("SELECT id FROM group_order_members WHERE group_order_id = ? AND user_id = ?");
        $already->execute([$go['id'], $userId]);
        if ($already->fetch()) {
            echo json_encode(['success' => true, 'message' => 'You are already in this group.', 'redirect' => url("pages/group-order.php?code={$code}")]);
            exit;
        }

        $db->prepare("INSERT INTO group_order_members (group_order_id, user_id) VALUES (?, ?)")->execute([$go['id'], $userId]);

        echo json_encode([
            'success'  => true,
            'message'  => '✅ Joined the group order!',
            'redirect' => url("pages/group-order.php?code={$code}"),
        ]);
        break;

    // ── Add item to group order ───────────────────────────────
    case 'add_item':
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Please sign in.']);
            exit;
        }

        $goId      = (int)($data['group_order_id'] ?? 0);
        $productId = (int)($data['product_id'] ?? 0);
        $qty       = max(1, (int)($data['quantity'] ?? 1));

        // Get member record
        $member = $db->prepare("SELECT gom.id FROM group_order_members gom JOIN group_orders go ON go.id = gom.group_order_id WHERE go.id = ? AND gom.user_id = ? AND go.status = 'open'");
        $member->execute([$goId, $userId]);
        $member = $member->fetch();
        if (!$member) {
            echo json_encode(['success' => false, 'message' => 'You are not a member of this group order.']);
            exit;
        }

        // Check product exists
        $prod = $db->prepare("SELECT id, name, price, stock_qty FROM products WHERE id = ? AND status = 'active'");
        $prod->execute([$productId]);
        $prod = $prod->fetch();
        if (!$prod) {
            echo json_encode(['success' => false, 'message' => 'Product not available.']);
            exit;
        }

        // Upsert item
        $existing = $db->prepare("SELECT id, quantity FROM group_order_items WHERE group_order_id = ? AND member_id = ? AND product_id = ?");
        $existing->execute([$goId, $member['id'], $productId]);
        $existing = $existing->fetch();

        if ($existing) {
            $db->prepare("UPDATE group_order_items SET quantity = quantity + ? WHERE id = ?")->execute([$qty, $existing['id']]);
        } else {
            $db->prepare("INSERT INTO group_order_items (group_order_id, member_id, product_id, quantity) VALUES (?,?,?,?)")->execute([$goId, $member['id'], $productId, $qty]);
        }

        echo json_encode(['success' => true, 'message' => "✅ {$prod['name']} added to group order!"]);
        break;

    // ── Remove item ───────────────────────────────────────────
    case 'remove_item':
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Please sign in.']);
            exit;
        }
        $itemId = (int)($data['item_id'] ?? 0);
        // Only remove own items
        $db->prepare("DELETE goi FROM group_order_items goi JOIN group_order_members gom ON goi.member_id = gom.id WHERE goi.id = ? AND gom.user_id = ?")->execute([$itemId, $userId]);
        echo json_encode(['success' => true]);
        break;

    // ── Place / checkout the group order ─────────────────────
    case 'place':
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Please sign in.']);
            exit;
        }
        $goId = (int)($data['group_order_id'] ?? 0);

        // Only organiser can place
        $go = $db->prepare("SELECT * FROM group_orders WHERE id = ? AND organiser_id = ? AND status = 'open'");
        $go->execute([$goId, $userId]);
        $go = $go->fetch();
        if (!$go) {
            echo json_encode(['success' => false, 'message' => 'Only the organiser can place this order.']);
            exit;
        }

        // Move all items to cart
        $items = $db->prepare("
            SELECT goi.product_id, SUM(goi.quantity) AS total_qty
            FROM group_order_items goi
            JOIN group_order_members gom ON goi.member_id = gom.id
            WHERE goi.group_order_id = ?
            GROUP BY goi.product_id
        ");
        $items->execute([$goId]);
        $items = $items->fetchAll();

        foreach ($items as $item) {
            $check = $db->prepare("SELECT id FROM cart_items WHERE user_id = ? AND product_id = ?");
            $check->execute([$userId, $item['product_id']]);
            if ($check->fetch()) {
                $db->prepare("UPDATE cart_items SET quantity = quantity + ? WHERE user_id = ? AND product_id = ?")->execute([$item['total_qty'], $userId, $item['product_id']]);
            } else {
                $db->prepare("INSERT INTO cart_items (user_id, product_id, quantity) VALUES (?,?,?)")->execute([$userId, $item['product_id'], $item['total_qty']]);
            }
        }

        $db->prepare("UPDATE group_orders SET status = 'placed' WHERE id = ?")->execute([$goId]);

        $cartCount = $db->prepare("SELECT SUM(quantity) FROM cart_items WHERE user_id = ?");
        $cartCount->execute([$userId]);

        echo json_encode([
            'success'    => true,
            'message'    => '🛒 All items moved to your cart!',
            'cart_count' => (int)$cartCount->fetchColumn(),
            'redirect'   => url('pages/cart.php'),
        ]);
        break;

    // ── Cancel group order ────────────────────────────────────
    case 'cancel':
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Please sign in.']);
            exit;
        }
        $goId = (int)($data['group_order_id'] ?? 0);
        $db->prepare("UPDATE group_orders SET status = 'cancelled' WHERE id = ? AND organiser_id = ?")->execute([$goId, $userId]);
        echo json_encode(['success' => true, 'message' => 'Group order cancelled.', 'redirect' => url('pages/group-buys.php')]);
        break;

    // ── Update settings ───────────────────────────────────────
    case 'update':
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Please sign in.']);
            exit;
        }
        $goId = (int)($data['group_order_id'] ?? 0);

        $go = $db->prepare("SELECT id FROM group_orders WHERE id = ? AND organiser_id = ? AND status = 'open'");
        $go->execute([$goId, $userId]);
        if (!$go->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Not authorised.']);
            exit;
        }

        $title        = trim($data['title'] ?? '');
        $hasDeadline  = !empty($data['has_deadline']);
        $deadlineAt   = $hasDeadline ? ($data['deadline_at'] ?? null) : null;
        $reminderType = $data['reminder_type'] ?? null;
        $paymentType  = in_array($data['payment_type'] ?? '', ['organiser', 'individual']) ? $data['payment_type'] : 'individual';
        $orgLimit     = ($paymentType === 'organiser') ? (float)($data['organiser_limit'] ?? 0) : null;
        $maxMembers   = max(2, min(50, (int)($data['max_members'] ?? 20)));

        $db->prepare("UPDATE group_orders SET title=?, has_deadline=?, deadline_at=?, reminder_type=?, payment_type=?, organiser_limit=?, max_members=? WHERE id=?")
            ->execute([$title, $hasDeadline ? 1 : 0, $deadlineAt, $reminderType, $paymentType, $orgLimit, $maxMembers, $goId]);

        echo json_encode(['success' => true, 'message' => '✅ Settings saved.']);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}
