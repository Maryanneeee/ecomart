<?php
// pages/login.php
require_once __DIR__ . '/../includes/bootstrap.php';

// Already logged in? Redirect home
if (isLoggedIn()) redirect('');

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();

  $email    = trim($_POST['email'] ?? '');
  $password = $_POST['password'] ?? '';

  if (empty($email) || empty($password)) {
    $errors['general'] = 'Please enter both email and password.';
  } else {
    $db = getDB();
    // 1. We added preferred_lang to this query!
    $stmt = $db->prepare('SELECT id, name, password_hash, role, preferred_lang, is_active FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $u = $stmt->fetch();

    if ($u && password_verify($password, $u['password_hash'])) {

      if (isset($u['is_active']) && $u['is_active'] == 0) {
        $errors['general'] = 'Your account has been deactivated.';
      } else {
        // 2. Set the language in the session BEFORE logging them in
        $_SESSION['user_lang'] = $u['preferred_lang'] ?? 'en';

        // 3. Log them in
        $user = ['id' => $u['id'], 'name' => $u['name'], 'email' => $email, 'role' => $u['role']];
        loginUser($user);

        flashSuccess(('Welcome back, ') . $u['name'] . '! 🎉');
        redirect($u['role'] === 'seller' ? 'pages/dashboard.php' : '');
      }
    } else {
      $errors['general'] = 'Invalid email or password.';
    }
  }
}

$pageTitle = 'Sign In';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="auth-page">
  <div class="auth-card">
    <div class="auth-card__logo">🌿</div>
    <h1 class="auth-card__title"><?= ('Welcome Back') ?></h1>
    <p class="auth-card__sub"><?= ('Sign in to continue to EcoMart') ?></p>

    <?php if (isset($errors['general'])): ?>
      <div style="background:#FFEBEE; color:#C62828; padding:1rem; border-radius:8px; margin-bottom:1rem; font-size:0.9rem;">
        <?= e($errors['general']) ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="">
      <?= csrfField() ?>

      <div class="form-group">
        <label class="form-label" for="email"><?= ('Email Address') ?></label>
        <input
          type="email" id="email" name="email"
          class="form-input"
          value="<?= e($email) ?>"
          placeholder="you@example.com"
          required autocomplete="email">
      </div>

      <div class="form-group">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:.3rem;">
          <label class="form-label" for="password" style="margin-bottom:0;"><?= ('Password') ?></label>
          <a href="<?= url('pages/forgot-password.php') ?>" style="font-size:0.8rem; color:var(--primary); text-decoration:none; font-weight:500;">
            <?= ('Forgot password?') ?>
          </a>
        </div>
        <input
          type="password" id="password" name="password"
          class="form-input"
          placeholder="••••••••"
          required autocomplete="current-password">
      </div>

      <button type="submit" class="btn btn--secondary btn--full btn--lg" style="margin-top:.5rem;">
        <?= ('Sign In') ?>
      </button>
    </form>

    <div class="auth-footer">
      <?= ('Don\'t have an account?') ?> <a href="<?= url('pages/register.php') ?>"><?= ('Create one') ?></a>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>