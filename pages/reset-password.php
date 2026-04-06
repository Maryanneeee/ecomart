<?php
// pages/reset-password.php
require_once __DIR__ . '/../includes/bootstrap.php';

$token = $_GET['token'] ?? '';
$error = '';

if (empty($token)) {
  flashError("Invalid or missing password reset link.");
  redirect('pages/login.php');
}

$db = getDB();
// Find the user and make sure the token hasn't expired!
$stmt = $db->prepare('SELECT id FROM users WHERE reset_token = ? AND reset_expires > NOW() LIMIT 1');
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
  flashError("This password reset link is invalid or has expired. Please request a new one.");
  redirect('pages/forgot-password.php');
}

// If form is submitted with new password
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();

  $password = $_POST['password'] ?? '';
  $confirm  = $_POST['confirm'] ?? '';

  if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/', $password)) {
    $error = 'Password must be at least 8 characters long and include an uppercase letter, a lowercase letter, a number, and a special character.';
  } elseif ($password !== $confirm) {
    $error = 'Passwords do not match.';
  } else {
    // Hash the new password, clear the tokens
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $updateStmt = $db->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?');
    $updateStmt->execute([$hash, $user['id']]);

    flashSuccess("Password successfully changed! You can now sign in.");
    redirect('pages/login.php');
  }
}

$pageTitle = 'Create New Password';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="auth-page">
  <div class="auth-card">
    <div class="auth-card__logo">🌿</div>
    <h1 class="auth-card__title">Create New Password</h1>
    <p class="auth-card__sub">Please enter your new password below.</p>

    <?php if ($error): ?>
      <div style="background:#FFEBEE; color:#C62828; padding:1rem; border-radius:8px; margin-bottom:1rem; font-size:0.9rem;">
        <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="">
      <?= csrfField() ?>

      <div class="form-group">
        <label class="form-label" for="password">New Password</label>
        <div style="position:relative;">
          <input
            type="password" id="password" name="password"
            class="form-input"
            placeholder="Min 8 chars, 1 uppercase, 1 symbol"
            required autocomplete="new-password"
            style="width: 100%; padding-right: 40px;">
          <button type="button" onclick="togglePassword('password', this)" style="position:absolute; right:10px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; font-size:1.1rem; color:var(--text-muted); padding:0;">
            👁️
          </button>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="confirm">Confirm Password</label>
        <div style="position:relative;">
          <input
            type="password" id="confirm" name="confirm"
            class="form-input"
            placeholder="Repeat your new password"
            required autocomplete="new-password"
            style="width: 100%; padding-right: 40px;">
          <button type="button" onclick="togglePassword('confirm', this)" style="position:absolute; right:10px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; font-size:1.1rem; color:var(--text-muted); padding:0;">
            👁️
          </button>
        </div>
      </div>

      <button type="submit" class="btn btn--secondary btn--full btn--lg" style="margin-top:.5rem;">
        Save Password
      </button>
    </form>
  </div>
</div>

<script>
  function togglePassword(fieldId, btn) {
    const input = document.getElementById(fieldId);
    if (input.type === "password") {
      input.type = "text";
    } else {
      input.type = "password";
    }
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>