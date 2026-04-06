<?php
// includes/bootstrap.php
// Force the system to use East Africa Time (Nairobi)
date_default_timezone_set('Africa/Nairobi');
// Include this ONE file at the top of every page.
// It loads config, DB, session, and helpers in the correct order.

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/delivery.php';

// ── Sync session role & language from DB ─────────────────────────────────
// Only runs once every 30 minutes per session — never on every request.
if (!empty($_SESSION['user_id'])) {
  $__now = time();
  $__due = empty($_SESSION['role_synced_at']) || ($__now - $_SESSION['role_synced_at']) > 1800;

  if ($__due) {
    try {
      // 1. We added preferred_lang to this query!
      $__stmt = getDB()->prepare("SELECT role, name, is_active, preferred_lang FROM users WHERE id = ? LIMIT 1");
      $__stmt->execute([$_SESSION['user_id']]);
      $__u = $__stmt->fetch();

      if ($__u && !empty($__u['is_active'])) {
        $_SESSION['user_role']      = $__u['role'];
        $_SESSION['user_name']      = $__u['name'];
        $_SESSION['user_lang']      = $__u['preferred_lang']; // 2. Store it in the session!
        $_SESSION['role_synced_at'] = $__now;
      } else {
        session_destroy();
        header('Location: ' . APP_URL . '/pages/login.php');
        exit;
      }
      unset($__stmt, $__u);
    } catch (Exception $__e) { /* DB not ready — skip silently */
    }
  }
  unset($__now, $__due);
}

// ── Apply the Language globally ──────────────────────────────────────────
// If the user has a language saved, use it. Otherwise, default to English ('en').
$currentLang = $_SESSION['user_lang'] ?? 'en';
