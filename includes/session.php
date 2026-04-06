<?php
// includes/session.php
// Start session and provide auth helper functions

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => false,    // Set true when using HTTPS
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// ── Auth Helpers ──────────────────────────────────────────────

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/pages/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
}

function requireRole(string $role): void {
    requireLogin();
    if (($_SESSION['user_role'] ?? '') !== $role) {
        header('Location: ' . APP_URL . '/?error=unauthorized');
        exit;
    }
}

function currentUser(): ?array {
    if (!isLoggedIn()) return null;
    return [
        'id'    => $_SESSION['user_id'],
        'name'  => $_SESSION['user_name'],
        'email' => $_SESSION['user_email'],
        'role'  => $_SESSION['user_role'],
    ];
}

function loginUser(array $user): void {
    session_regenerate_id(true); // Prevent session fixation
    $_SESSION['user_id']    = $user['id'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'];
}

function logoutUser(): void {
    $_SESSION = [];
    session_destroy();
}

// ── CSRF Protection ───────────────────────────────────────────

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}

function verifyCsrf(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die(json_encode(['error' => 'Invalid CSRF token']));
    }
}

// ── Flash Messages ────────────────────────────────────────────

function setFlash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function getFlash(): array {
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function flashSuccess(string $msg): void { setFlash('success', $msg); }
function flashError(string $msg): void   { setFlash('error',   $msg); }
function flashInfo(string $msg): void    { setFlash('info',    $msg); }

// ── Cart Count (for nav badge) ────────────────────────────────

function cartCount(): int {
    if (!isLoggedIn()) return (int)($_SESSION['guest_cart_count'] ?? 0);
    try {
        $db   = getDB();
        $stmt = $db->prepare('SELECT SUM(quantity) FROM cart_items WHERE user_id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        return (int)($stmt->fetchColumn() ?? 0);
    } catch (Exception $e) {
        return 0;
    }
}
