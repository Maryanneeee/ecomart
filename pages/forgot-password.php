<?php
// pages/forgot-password.php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mailer.php';

// Already logged in? Redirect home
if (isLoggedIn()) redirect('');

$success = false;
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();

  $email = trim($_POST['email'] ?? '');

  if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $error = 'Please enter a valid email address.';
  } else {
    $db = getDB();
    $stmt = $db->prepare('SELECT id, name FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    $success = true; // Always show success to prevent email guessing

    if ($user) {
      $token = bin2hex(random_bytes(32));
      $expires = date('Y-m-d H:i:s', time() + 3600);

      $updateStmt = $db->prepare('UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?');
      $updateStmt->execute([$token, $expires, $user['id']]);

      sendPasswordResetEmail($email, $user['name'], $token);
    }
  }
}

$pageTitle = 'Forgot Password';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="auth-page">
  <div class="auth-card">
    <div class="auth-card__logo">🌿</div>
    <h1 class="auth-card__title">Reset Password</h1>

    <?php if ($success): ?>
      <p class="auth-card__sub" style="color:var(--text); margin-bottom:1.5rem;">
        If an account exists for <strong><?= e($email) ?></strong>, we have sent a password reset link.
      </p>
      <div style="background:#E8F5E9; color:#1B5E20; padding:1rem; border-radius:8px; margin-bottom:1.5rem; font-size:0.95rem; line-height:1.4;">
        📩 Please check your inbox and spam folder. The link will expire in 1 hour.
      </div>
      <a href="<?= url('pages/login.php') ?>" class="btn btn--outline btn--full btn--lg">
        Return to Sign In
      </a>

    <?php else: ?>
      <p class="auth-card__sub" style="margin-bottom:1.5rem;">
        Enter your registered email address and we will send you a link to reset your password.
      </p>

      <?php if ($error): ?>
        <div style="background:#FFEBEE; color:#C62828; padding:1rem; border-radius:8px; margin-bottom:1rem; font-size:0.9rem;">
          <?= e($error) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="">
        <?= csrfField() ?>

        <div class="form-group">
          <label class="form-label" for="email">Email Address</label>
          <input
            type="email" id="email" name="email"
            class="form-input"
            value="<?= e($email) ?>"
            placeholder="you@example.com"
            required autocomplete="email">
        </div>

        <button type="submit" class="btn btn--secondary btn--full btn--lg" style="margin-top:.5rem;">
          Send Reset Link 📩
        </button>
      </form>

      <div class="auth-footer" style="margin-top:2rem;">
        <a href="<?= url('pages/login.php') ?>" style="color:var(--text-muted); text-decoration:none; font-weight:500;">
          ← Back to Sign In
        </a>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>