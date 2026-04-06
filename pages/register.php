<?php
// pages/register.php
require_once __DIR__ . '/../includes/bootstrap.php';

// Already logged in? Redirect home
if (isLoggedIn()) redirect('');

$errors = [];
$values = ['name' => '', 'email' => '', 'phone' => '', 'role' => 'customer', 'region' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();

  $name     = trim($_POST['name']     ?? '');
  $email    = trim($_POST['email']    ?? '');
  $password = $_POST['password']      ?? '';
  $confirm  = $_POST['confirm']       ?? '';
  $role     = in_array($_POST['role'] ?? '', ['customer', 'seller']) ? $_POST['role'] : 'customer';
  $region   = trim($_POST['region']   ?? '');
  $lang     = in_array($_POST['lang'] ?? '', array_keys(SUPPORTED_LANGS)) ? $_POST['lang'] : 'en';

  // Grab the full formatted international number from the hidden input
  $phone = trim($_POST['full_phone'] ?? '');
  $displayPhone = trim($_POST['phone'] ?? ''); // Used to repopulate the input UI

  $values = compact('name', 'email', 'role', 'region');
  $values['phone'] = $displayPhone;

  // --- STRICT VALIDATION RULES ---

  // Name: Must be 3-50 characters, letters, spaces, and hyphens only (NO NUMBERS)
  if (!preg_match('/^[a-zA-Z\s\-\']{3,50}$/', $name)) {
    $errors['name'] = 'Name must be 3-50 characters long and contain only letters.';
  }

  // Email: Must follow strict name@domain.com format
  if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $email)) {
    $errors['email'] = 'Enter a valid email address';
  }

  // Password: Min 8 chars, 1 uppercase, 1 lowercase, 1 number, 1 special character
  if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/', $password)) {
    $errors['password'] = 'Password must be at least 8 characters long and include an uppercase letter, a lowercase letter, a number, and a special character.';
  }

  if ($password !== $confirm) {
    $errors['confirm'] = 'Passwords do not match.';
  }

  // Phone: Validates the combined string (+254712345678)
  if ($phone && !preg_match('/^\+?[0-9]{9,15}$/', $phone)) {
    $errors['phone'] = 'Enter a valid phone number.';
  }

  // Region: Strengthened validation. Must be 3 to 50 characters, letters only.
  if ($region && !preg_match('/^[a-zA-Z\s\-\']{3,50}$/', $region)) {
    $errors['region'] = 'City/Region must be at least 3 letters long and contain no numbers or special characters.';
  }


  if (empty($errors)) {
    $db = getDB();
    // Check email uniqueness
    $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
      $errors['email'] = 'This email is already registered.';
    } else {
      $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

      // 1. Generate a secure random token for the email link
      $token = bin2hex(random_bytes(32));

      // 2. We updated the INSERT to include email_verify_token and email_verified
      $stmt = $db->prepare('
                INSERT INTO users (name, email, password_hash, phone, role, region, preferred_lang, email_verify_token, email_verified)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
            ');
      $stmt->execute([$name, $email, $hash, $phone ?: null, $role, $region ?: null, $lang, $token]);

      // 3. Send the Verification Email using our new mailer helper!
      require_once __DIR__ . '/../includes/mailer.php';

      // We pass the email, their name, and the secret token to the mailer
      if (sendVerificationEmail($email, $name, $token)) {
        flashSuccess("Account created! 🎉 Please check your email to verify your account before logging in.");
      } else {
        // Fallback just in case the email server fails to connect
        flashSuccess("Account created! (Email delivery is delayed, but you can log in shortly).");
      }

      // 4. Send them to the login page instead of letting them in immediately
      redirect('pages/login.php');
    }
  }
}
$pageTitle = 'Create Account';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="auth-page">
  <div class="auth-card">
    <div class="auth-card__logo">🌿</div>
    <h1 class="auth-card__title"><?= ('Create Account') ?></h1>
    <p class="auth-card__sub">Join EcoMart — Africa's sustainable marketplace</p>

    <form method="POST" action="" id="registerForm">
      <?= csrfField() ?>

      <div class="form-group">
        <label class="form-label"><?= ('I want to') ?></label>
        <div style="display:flex; gap:.75rem;">
          <label style="flex:1; cursor:pointer;">
            <input type="radio" name="role" value="customer" <?= ($values['role'] === 'customer') ? 'checked' : '' ?> style="margin-right:.4rem;">
            🛒 Shop
          </label>
          <label style="flex:1; cursor:pointer;">
            <input type="radio" name="role" value="seller" <?= ($values['role'] === 'seller') ? 'checked' : '' ?> style="margin-right:.4rem;">
            🏪 Sell
          </label>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="name"><?= ('Full Name') ?></label>
        <input
          type="text" id="name" name="name"
          class="form-input <?= isset($errors['name']) ? 'error' : '' ?>"
          value="<?= e($values['name']) ?>"
          placeholder=""
          required autocomplete="name">
        <?php if (isset($errors['name'])): ?>
          <p class="form-error" style="color:var(--danger); font-size:0.8rem; margin-top:0.25rem;"><?= e($errors['name']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="email"><?= ('Email Address') ?></label>
        <input
          type="email" id="email" name="email"
          class="form-input <?= isset($errors['email']) ? 'error' : '' ?>"
          value="<?= e($values['email']) ?>"
          placeholder=""
          required autocomplete="email">
        <?php if (isset($errors['email'])): ?>
          <p class="form-error" style="color:var(--danger); font-size:0.8rem; margin-top:0.25rem;"><?= e($errors['email']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="phone"><?= ('Phone Number') ?> <span class="text-muted" style="font-weight: normal; font-size: 0.8rem;">(for M-Pesa or Airtel payments)</span></label>
        <input
          type="tel" id="phone" name="phone"
          class="form-input <?= isset($errors['phone']) ? 'error' : '' ?>"
          value="<?= e($values['phone']) ?>"
          placeholder=""
          autocomplete="tel">

        <input type="hidden" id="full_phone" name="full_phone">

        <?php if (isset($errors['phone'])): ?>
          <p class="form-error" style="color:var(--danger); font-size:0.8rem; margin-top:0.25rem;"><?= e($errors['phone']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="region"><?= ('Your City / Region') ?></label>
        <input
          type="text" id="region" name="region"
          class="form-input <?= isset($errors['region']) ? 'error' : '' ?>"
          value="<?= e($values['region']) ?>"
          placeholder="e.g., Nairobi">
        <?php if (isset($errors['region'])): ?>
          <p class="form-error" style="color:var(--danger); font-size:0.8rem; margin-top:0.25rem;"><?= e($errors['region']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="lang"><?= ('Preferred Language') ?></label>
        <select id="lang" name="lang" class="form-select">
          <?php foreach (SUPPORTED_LANGS as $code => $label): ?>
            <option value="<?= e($code) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label" for="password"><?= ('Password') ?></label>
        <div style="position:relative;">
          <input
            type="password" id="password" name="password"
            class="form-input <?= isset($errors['password']) ? 'error' : '' ?>"
            placeholder="Min 8 chars, 1 uppercase, 1 number, 1 symbol"
            required autocomplete="new-password"
            style="width: 100%; padding-right: 40px;">
          <button type="button" onclick="togglePassword('password', this)" style="position:absolute; right:10px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; font-size:1.1rem; color:var(--text-muted); padding:0;">
            👁️
          </button>
        </div>
        <?php if (isset($errors['password'])): ?>
          <p class="form-error" style="color:var(--danger); font-size:0.8rem; margin-top:0.25rem; line-height:1.4;"><?= e($errors['password']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label class="form-label" for="confirm"><?= ('Confirm Password') ?></label>
        <div style="position:relative;">
          <input
            type="password" id="confirm" name="confirm"
            class="form-input <?= isset($errors['confirm']) ? 'error' : '' ?>"
            placeholder="Repeat your password"
            required autocomplete="new-password"
            style="width: 100%; padding-right: 40px;">
          <button type="button" onclick="togglePassword('confirm', this)" style="position:absolute; right:10px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; font-size:1.1rem; color:var(--text-muted); padding:0;">
            👁️
          </button>
        </div>
        <?php if (isset($errors['confirm'])): ?>
          <p class="form-error" style="color:var(--danger); font-size:0.8rem; margin-top:0.25rem;"><?= e($errors['confirm']) ?></p>
        <?php endif; ?>
      </div>

      <button type="submit" class="btn btn--secondary btn--full btn--lg" style="margin-top:.5rem;">
        Create Account
      </button>
    </form>

    <div class="auth-footer">
      Already have an account? <a href="<?= url('pages/login.php') ?>">Sign in</a>
    </div>
  </div>
</div>

<script>
  function togglePassword(fieldId, btn) {
    const input = document.getElementById(fieldId);
    if (input.type === "password") {
      input.type = "text";
    } else {
      input.type = "password";
      btn.textContent = "👁️";
    }
  }
</script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/css/intlTelInput.css">
<style>
  /* This prevents the library from shrinking your beautiful form-input */
  .iti {
    width: 100%;
    display: block;
  }
</style>
<script src="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/js/intlTelInput.min.js"></script>
<script>
  document.addEventListener('DOMContentLoaded', function() {
    const phoneInputField = document.querySelector("#phone");
    const fullPhoneInput = document.querySelector("#full_phone");
    const registerForm = document.querySelector("#registerForm");

    // Initialize the Country Dropdown
    const phoneInputInit = window.intlTelInput(phoneInputField, {
      initialCountry: "ke",
      preferredCountries: ["ke", "ug", "tz", "rw", "za", "ng"],
      utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/js/utils.js",
    });

    // Before submit, extract the full formatted number (+254...) and put it in the hidden input
    registerForm.addEventListener("submit", function() {
      fullPhoneInput.value = phoneInputInit.getNumber();
    });
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>