<?php
// pages/order-confirmation.php
error_reporting(0);
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db = getDB();
$orderId = (int)($_GET['id'] ?? 0);
$userId = $_SESSION['user_id'];

if (!$orderId) {
  redirect('pages/dashboard.php');
}

// Fetch Order
$stmt = $db->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch();

// FORCE-FETCH the User to guarantee we have the phone number
$userStmt = $db->prepare("SELECT name, phone FROM users WHERE id = ?");
$userStmt->execute([$userId]);
$user = $userStmt->fetch();

if (!$order) {
  redirect('pages/dashboard.php');
}

if ($order['payment_status'] !== 'paid') {
  $db->prepare("UPDATE orders SET payment_status = 'paid', status = 'processing' WHERE id = ?")->execute([$orderId]);

  // AFRICA'S TALKING LIVE CONFIG
  if (!empty($user['phone'])) {
    $username = "Ecomart_Live";
    $apiKey   = "atsk_281feac11ef67401fbc6b83c05612bceded928b8a0f06eeabdb933c0ee9bbb81975b0240";
    $url      = "https://api.africastalking.com/version1/messaging";

    $to       = $user['phone'];
    $firstName = explode(' ', trim($user['name'] ?? 'Customer'))[0];
    $totalFormatted = number_format($order['total'], 2);

    $message = "Hello $firstName! Your payment of KES $totalFormatted was successful. Order #$orderId is confirmed. Thanks for shopping with EcoMart!";

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
      'username' => $username,
      'to'       => $to,
      'message'  => $message
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
      'apiKey: ' . $apiKey,
      'Content-Type: application/x-www-form-urlencoded'
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    curl_close($ch);
  }

  $db->prepare("DELETE FROM cart_items WHERE user_id = ?")->execute([$userId]);
}

$pageTitle = 'Order Confirmed';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="text-align:center; padding: 4rem 1rem;">
  <h1 style="color:#00A651;">✓ Payment Successful!</h1>
  <p>Thank you, <?= htmlspecialchars($user['name'] ?? 'Customer') ?>.</p>

  <div style="background:#fff; border:1px solid #113f88ff; border-radius:12px; padding:2rem; max-width:500px; margin: 2rem auto; text-align:left;">
    <p><strong>Order Number:</strong> #<?= $orderId ?></p>
    <p><strong>Total Paid:</strong> KES <?= number_format($order['total'], 2) ?></p>
    <p><strong>SMS Sent To:</strong> <?= htmlspecialchars($user['phone'] ?? 'No number provided') ?></p>
  </div>

  <div style="margin-top: 2rem;">
    <a href="<?= url('pages/orders.php') ?>" class="btn btn--secondary">View My Orders</a>
    <a href="<?= url('index.php') ?>" class="btn btn--secondary" style="margin-left: 10px;">Continue Shopping</a>
  </div>

  <?php require_once __DIR__ . '/../includes/footer.php'; ?>