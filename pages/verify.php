<?php
// pages/verify.php
require_once __DIR__ . '/../includes/bootstrap.php';

$token = $_GET['token'] ?? '';

if (empty($token)) {
  flashError("Invalid verification link.");
  redirect('pages/login.php');
}

$db = getDB();
$stmt = $db->prepare('SELECT id, name FROM users WHERE email_verify_token = ? LIMIT 1');
$stmt->execute([$token]);
$user = $stmt->fetch();

if ($user) {
  // Mark email as verified and clear the token so it can't be used again
  $updateStmt = $db->prepare('UPDATE users SET email_verified = 1, email_verify_token = NULL WHERE id = ?');
  $updateStmt->execute([$user['id']]);

  flashSuccess("Email successfully verified! Welcome to EcoMart, {$user['name']}! 🎉");
  redirect('pages/login.php');
} else {
  flashError("This verification link is invalid or has already been used.");
  redirect('pages/login.php');
}
