<?php
// pages/account.php — User account & profile editing
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];

// Fetch full user record
$stmt = $db->prepare("SELECT *, UNIX_TIMESTAMP(created_at) AS created_ts FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

// Default sustPref from DB (used on GET; overwritten on POST)
$sustPref = max(1, min(10, (int)($user['sustainability_pref'] ?? 5)));

if (!$user) {
  flashError('Account not found.');
  redirect('pages/login.php');
}

$success = [];
$errors  = [];

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $section = $_POST['section'] ?? '';

  // CSRF
  if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    $errors[] = 'Security check failed. Please refresh and try again.';
  } else {

    // ── Profile section ───────────────────────────────────
    if ($section === 'profile') {
      $name   = trim($_POST['name'] ?? '');
      $phone  = trim($_POST['full_phone'] ?? ''); // Fetched from the hidden intl-tel-input field
      $region = trim($_POST['region'] ?? '');
      $lang   = in_array($_POST['preferred_lang'] ?? '', array_keys(SUPPORTED_LANGS)) ? $_POST['preferred_lang'] : 'en';
      $sustPref = max(1, min(10, (int)($_POST['sustainability_pref'] ?? 5)));

      // Strict Validations (Mirrored from register.php)
      if (!preg_match('/^[a-zA-Z\s\-\']{2,50}$/', $name)) {
        $errors[] = 'Name must be 2-50 characters long and contain only letters.';
      }
      if ($phone && !preg_match('/^\+?[0-9]{9,15}$/', $phone)) {
        $errors[] = 'Enter a valid international phone number.';
      }
      if ($region && !preg_match('/^[a-zA-Z\s\-\']{3,50}$/', $region)) {
        $errors[] = 'City/Region must be at least 3 letters long and contain no numbers.';
      }

      if (empty($errors)) {
        $db->prepare("
                    UPDATE users SET name=?, phone=?, region=?, preferred_lang=?,
                    sustainability_pref=?, updated_at=NOW() WHERE id=?
                ")->execute([$name, $phone ?: null, $region ?: null, $lang, $sustPref, $userId]);

        // Fix: Update the active session so the language/name changes instantly!
        $_SESSION['user_name'] = $name;
        $_SESSION['lang']      = $lang;
        $_SESSION['user_lang'] = $lang;

        $success[] = 'Profile updated successfully.';
        $user['name']   = $name;
        $user['phone']  = $phone;
        $user['region'] = $region;
        $user['preferred_lang']      = $lang;
        $user['sustainability_pref'] = $sustPref;
      }
    }

    // ── Email section ─────────────────────────────────────
    elseif ($section === 'email') {
      $newEmail = strtolower(trim($_POST['email'] ?? ''));
      $password = $_POST['confirm_password'] ?? '';

      if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
      } elseif (!password_verify($password, $user['password_hash'])) {
        $errors[] = 'Incorrect password. Please confirm your current password.';
      } else {
        // Check email not taken
        $check = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $check->execute([$newEmail, $userId]);
        if ($check->fetchColumn()) {
          $errors[] = 'That email address is already in use.';
        } else {
          $db->prepare("UPDATE users SET email=?, email_verified=0, updated_at=NOW() WHERE id=?")
            ->execute([$newEmail, $userId]);
          $success[] = 'Email updated successfully.';
          $user['email'] = $newEmail;
        }
      }
    }

    // ── Password section ──────────────────────────────────
    elseif ($section === 'password') {
      $current = $_POST['current_password'] ?? '';
      $new     = $_POST['new_password'] ?? '';
      $confirm = $_POST['confirm_password'] ?? '';

      if (!password_verify($current, $user['password_hash'])) {
        $errors[] = 'Current password is incorrect.';
      } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/', $new)) {
        $errors[] = 'New password must be at least 8 characters long and include an uppercase letter, a lowercase letter, a number, and a special character.';
      } elseif ($new !== $confirm) {
        $errors[] = 'New passwords do not match.';
      } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $db->prepare("UPDATE users SET password_hash=?, updated_at=NOW() WHERE id=?")
          ->execute([$hash, $userId]);
        $success[] = 'Password changed successfully.';
      }
    }

    // ── Avatar upload ─────────────────────────────────────
    elseif ($section === 'avatar') {
      $file = $_FILES['avatar'] ?? null;
      if ($file && $file['error'] === UPLOAD_ERR_OK) {
        $mime = mime_content_type($file['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'])) {
          $errors[] = 'Please upload a JPG, PNG, WebP or GIF image.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
          $errors[] = 'Image must be under 2MB.';
        } else {
          $ext      = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime];
          $filename = 'avatar_' . $userId . '_' . time() . '.' . $ext;
          $dir      = __DIR__ . '/../assets/images/uploads/avatars/';
          if (!is_dir($dir)) mkdir($dir, 0755, true);
          if (move_uploaded_file($file['tmp_name'], $dir . $filename)) {
            // Delete old avatar
            if (!empty($user['avatar_url'])) {
              $old = __DIR__ . '/../assets/images/uploads/avatars/' . basename($user['avatar_url']);
              if (file_exists($old)) @unlink($old);
            }
            $avatarUrl = 'assets/images/uploads/avatars/' . $filename;
            $db->prepare("UPDATE users SET avatar_url=?, updated_at=NOW() WHERE id=?")
              ->execute([$avatarUrl, $userId]);
            $user['avatar_url'] = $avatarUrl;
            $success[] = 'Profile photo updated.';
          }
        }
      } else {
        $errors[] = 'Please select an image to upload.';
      }
    }

    // ── Delete account ────────────────────────────────────
    elseif ($section === 'delete') {
      $password = $_POST['delete_password'] ?? '';
      if (!password_verify($password, $user['password_hash'])) {
        $errors[] = 'Incorrect password. Account not deleted.';
      } else {
        // Soft delete
        $db->prepare("UPDATE users SET is_active=0, email=CONCAT('deleted_',id,'_',email), updated_at=NOW() WHERE id=?")
          ->execute([$userId]);
        session_destroy();
        header('Location: ' . url('?deleted=1'));
        exit;
      }
    }
  }
}

$pageTitle = 'My Account';
require_once __DIR__ . '/../includes/header.php';

$initials    = mb_strtoupper(mb_substr($user['name'], 0, 1));
$avatarUrl   = !empty($user['avatar_url']) ? url($user['avatar_url']) : null;
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/css/intlTelInput.css">
<style>
  .iti {
    width: 100%;
    display: block;
  }
</style>

<div class="container" style="max-width:860px; padding-top:2rem; padding-bottom:4rem;">

  <div style="margin-bottom:2rem;">
    <h1 style="font-size:1.5rem; font-weight:800; color:var(--primary);">👤 My Account</h1>
  </div>

  <?php foreach ($success as $msg): ?>
    <div class="flash flash--success" style="margin-bottom:1rem;">✅ <?= e($msg) ?></div>
  <?php endforeach; ?>
  <?php foreach ($errors as $msg): ?>
    <div class="flash flash--error" style="margin-bottom:1rem;">❌ <?= e($msg) ?></div>
  <?php endforeach; ?>

  <div style="display:grid; grid-template-columns:220px 1fr; gap:1.5rem; align-items:start;">

    <div>
      <div style="background:#fff; border:1px solid var(--border); border-radius:var(--radius-lg); padding:1.5rem; text-align:center; margin-bottom:1rem;">
        <div style="position:relative; display:inline-block; margin-bottom:1rem;">
          <?php if ($avatarUrl): ?>
            <img src="<?= e($avatarUrl) ?>" id="avatarPreview"
              style="width:88px; height:88px; border-radius:99px; object-fit:cover; border:3px solid var(--primary);">
          <?php else: ?>
            <div id="avatarPreview"
              style="width:88px; height:88px; border-radius:99px; background:linear-gradient(135deg,var(--primary),#2D5986);
                        display:flex; align-items:center; justify-content:center;
                        font-size:2rem; font-weight:800; color:#fff; margin:0 auto;">
              <?= $initials ?>
            </div>
          <?php endif; ?>
          <label for="avatarInput" title="Change photo"
            style="position:absolute; bottom:0; right:0; width:26px; height:26px; border-radius:99px;
                        background:var(--primary); color:#fff; display:flex; align-items:center;
                        justify-content:center; cursor:pointer; font-size:.8rem; border:2px solid #fff;">
            📷
          </label>
        </div>

        <strong style="display:block; font-size:.95rem;"><?= e($user['name']) ?></strong>
        <span style="font-size:.78rem; color:var(--text-muted);"><?= e($user['email']) ?></span>

        <?php if (!empty($user['is_verified_seller'])): ?>
          <div style="margin-top:.5rem;">
            <span style="background:#E8F5E9; color:#1B5E20; font-size:.72rem; font-weight:700;
                         padding:.2rem .65rem; border-radius:99px;">✓ Verified Seller</span>
          </div>
        <?php endif; ?>

        <div style="margin-top:.5rem;">
          <span style="background:#E3F2FD; color:#1565C0; font-size:.72rem; font-weight:600;
                       padding:.2rem .65rem; border-radius:99px;">
            <?= ucfirst($user['role'] ?? 'customer') ?>
          </span>
        </div>

        <form method="POST" enctype="multipart/form-data" style="display:none;" id="avatarForm">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="avatar">
          <input type="file" id="avatarInput" name="avatar" accept="image/*"
            onchange="previewAndUploadAvatar(this)">
        </form>
      </div>

      <div style="background:#fff; border:1px solid var(--border); border-radius:var(--radius-lg); overflow:hidden;">
        <?php
        $links = [
          ['#profile',  '👤', 'Profile'],
          ['#email',    '✉️',  'Email'],
          ['#password', '🔒', 'Password'],
          ['#preferences', '🌿', 'Preferences'],
          [url('pages/payment-settings.php'), '💳', 'Payment Settings'], // Link to Payment Settings added here!
          ['#danger',   '⚠️', 'Danger Zone'],
        ];
        foreach ($links as [$href, $icon, $label]):
        ?>
          <a href="<?= $href ?>"
            style="display:flex; align-items:center; gap:.65rem; padding:.75rem 1rem;
                    font-size:.85rem; font-weight:500; color:var(--text); text-decoration:none;
                    border-bottom:1px solid var(--border); transition:background .15s;"
            onmouseover="this.style.background='var(--bg)'"
            onmouseout="this.style.background=''">
            <span><?= $icon ?></span> <?= $label ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <div style="display:flex; flex-direction:column; gap:1.25rem;">

      <div id="profile" class="account-card">
        <h2 class="account-card__title">👤 Profile Information</h2>
        <form method="POST" id="profileForm">
          <?= csrfField() ?>
          <input type="hidden" name="section" value="profile">

          <div class="form-grid-2">
            <div class="form-group">
              <label class="form-label"><?= ('Full Name') ?> *</label>
              <input type="text" name="name" class="form-input"
                value="<?= e($user['name']) ?>" required maxlength="255">
            </div>
            <div class="form-group">
              <label class="form-label"><?= ('Phone Number') ?></label>
              <input type="tel" id="phone" name="phone" class="form-input" value="<?= e($user['phone'] ?? '') ?>">
              <input type="hidden" id="full_phone" name="full_phone" value="<?= e($user['phone'] ?? '') ?>">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label"><?= ('Region / City') ?></label>
            <select name="region" class="form-select" required style="width: 100%;">
              <option value="">— <?= ('Select your city') ?> —</option>
              <?php
              $kenyanTowns = ['Nairobi', 'Mombasa', 'Nakuru', 'Kisumu', 'Eldoret', 'Thika', 'Kakamega', 'Nyeri', 'Machakos', 'Malindi', 'Naivasha', 'Kitale', 'Garissa', 'Meru', 'Embu', 'Nanyuki', 'Kiambu'];
              sort($kenyanTowns);
              foreach ($kenyanTowns as $town): ?>
                <option value="<?= $town ?>" <?= (($user['region'] ?? '') === $town) ? 'selected' : '' ?>><?= $town ?></option>
              <?php endforeach; ?>
              <option value="Other" <?= (($user['region'] ?? '') === 'Other') ? 'selected' : '' ?>>🌍 <?= ('Other / International') ?></option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label"><?= ('Preferred Language') ?></label>
            <select name="preferred_lang" class="form-select">
              <?php foreach (SUPPORTED_LANGS as $code => $label): ?>
                <option value="<?= e($code) ?>" <?= (($user['preferred_lang'] ?? 'en') === $code) ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div id="email" class="account-card">
            <h2 class="account-card__title">✉️ Email Address</h2>
            <p style="font-size:.85rem; color:var(--text-muted); margin-bottom:1rem;">
              Current: <strong><?= e($user['email']) ?></strong>
              <?php if (!empty($user['email_verified'])): ?>
                <span style="color:#2E7D32; font-size:.75rem; font-weight:600;">✓ Verified</span>
              <?php else: ?>
                <span style="color:#E65100; font-size:.75rem; font-weight:600;">⚠ Not verified</span>
              <?php endif; ?>
            </p>
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="section" value="email">
              <div class="form-group">
                <label class="form-label">New Email Address</label>
                <input type="email" name="email" class="form-input"
                  placeholder="new@example.com" required>
              </div>
              <div class="form-group">
                <label class="form-label">Confirm with your Password</label>
                <input type="password" name="confirm_password" class="form-input"
                  placeholder="Your current password" required>
              </div>
              <button type="submit" class="btn btn--primary">✉️ Update Email</button>
            </form>
          </div>

          <div id="password" class="account-card">
            <h2 class="account-card__title">🔒 Change Password</h2>
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="section" value="password">
              <div class="form-group">
                <label class="form-label"><?= ('Current Password') ?></label>
                <div style="position:relative;">
                  <input type="password" name="current_password" id="pwdCurrent" class="form-input"
                    placeholder="••••••••" required>
                  <button type="button" onclick="togglePwd('pwdCurrent')"
                    style="position:absolute;right:.75rem;top:50%;transform:translateY(-50%);
                             background:none;border:none;cursor:pointer;font-size:1rem;">👁️</button>
                </div>
              </div>
              <div class="form-grid-2">
                <div class="form-group">
                  <label class="form-label"><?= ('New Password') ?></label>
                  <div style="position:relative;">
                    <input type="password" name="new_password" id="pwdNew" class="form-input"
                      placeholder="Min 8 chars, 1 uppercase, 1 symbol" required minlength="8"
                      oninput="checkPwdStrength(this.value)">
                    <button type="button" onclick="togglePwd('pwdNew')"
                      style="position:absolute;right:.75rem;top:50%;transform:translateY(-50%);
                               background:none;border:none;cursor:pointer;font-size:1rem;">👁️</button>
                  </div>
                  <div id="pwdStrengthBar" style="height:4px; border-radius:99px; margin-top:.4rem; background:var(--border); overflow:hidden;">
                    <div id="pwdStrengthFill" style="height:100%; width:0%; border-radius:99px; transition:.3s;"></div>
                  </div>
                  <p id="pwdStrengthLabel" style="font-size:.72rem; color:var(--text-muted); margin-top:.2rem;"></p>
                </div>
                <div class="form-group">
                  <label class="form-label">Confirm New Password</label>
                  <div style="position:relative;">
                    <input type="password" name="confirm_password" id="pwdConfirm" class="form-input"
                      placeholder="Repeat password" required>
                    <button type="button" onclick="togglePwd('pwdConfirm')"
                      style="position:absolute;right:.75rem;top:50%;transform:translateY(-50%);
                               background:none;border:none;cursor:pointer;font-size:1rem;">👁️</button>
                  </div>
                </div>
              </div>
              <button type="submit" class="btn btn--primary">🔒 Change Password</button>
            </form>
          </div>

          <div id="preferences" class="account-card">
            <h2 class="account-card__title">🌿 Shopping Preferences</h2>
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="section" value="profile">
              <input type="hidden" name="name" value="<?= e($user['name']) ?>">
              <input type="hidden" name="region" value="<?= e($user['region'] ?? '') ?>">
              <input type="hidden" name="full_phone" value="<?= e($user['phone'] ?? '') ?>">
              <input type="hidden" name="preferred_lang" value="<?= e($user['preferred_lang'] ?? 'en') ?>">

              <div class="form-group">
                <label class="form-label">
                  Sustainability Priority:
                  <strong id="sustDisplay" style="color:var(--primary);"><?= $sustPref ?>/10</strong>
                </label>
                <input type="range" name="sustainability_pref" min="1" max="10"
                  value="<?= $sustPref ?>" step="1" style="width:100%; accent-color:var(--accent);"
                  oninput="document.getElementById('sustDisplay').textContent=this.value+'/10'">
                <div style="display:flex; justify-content:space-between; font-size:.72rem; color:var(--text-muted); margin-top:.2rem;">
                  <span>1 — Not a priority</span><span>5 — Balanced</span><span>10 — Always eco first 🌿</span>
                </div>
              </div>

              <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:.75rem; margin-top:1.25rem; padding-top:1.25rem; border-top:1px solid var(--border);">
                <?php
                try {
                  $orderCount = (int)$db->query("SELECT COUNT(*) FROM orders WHERE user_id=$userId")->fetchColumn();
                } catch (Exception $e) {
                  $orderCount = 0;
                }
                try {
                  $wishlistCount = (int)$db->query("SELECT COUNT(*) FROM wishlist_items WHERE user_id=$userId")->fetchColumn();
                } catch (Exception $e) {
                  try {
                    $wishlistCount = (int)$db->query("SELECT COUNT(*) FROM wishlist WHERE user_id=$userId")->fetchColumn();
                  } catch (Exception $e2) {
                    $wishlistCount = 0;
                  }
                }
                $cartCount = cartCount();
                ?>
                <div style="text-align:center; background:var(--bg); border-radius:var(--radius); padding:.75rem;">
                  <div style="font-size:1.4rem; font-weight:800; color:var(--primary);"><?= $orderCount ?></div>
                  <div style="font-size:.72rem; color:var(--text-muted);">Orders</div>
                </div>
                <div style="text-align:center; background:var(--bg); border-radius:var(--radius); padding:.75rem;">
                  <div style="font-size:1.4rem; font-weight:800; color:#C62828;"><?= $wishlistCount ?></div>
                  <div style="font-size:.72rem; color:var(--text-muted);">Wishlisted</div>
                </div>
                <div style="text-align:center; background:var(--bg); border-radius:var(--radius); padding:.75rem;">
                  <div style="font-size:1.4rem; font-weight:800; color:#1565C0;"><?= $cartCount ?></div>
                  <div style="font-size:.72rem; color:var(--text-muted);">In Cart</div>
                </div>
              </div>

              <button type="submit" class="btn btn--primary" style="margin-top:1rem;">🌿 Save Preferences</button>
            </form>
          </div>

          <div id="danger" class="account-card" style="border-color:#FFCDD2;">
            <h2 class="account-card__title" style="color:#C62828;">⚠️ Danger Zone</h2>
            <p style="font-size:.85rem; color:var(--text-muted); margin-bottom:1rem;">
              Deleting your account is permanent. All your data including orders and wishlist will be removed.
            </p>
            <button type="button" class="btn btn--sm"
              style="background:#FFF5F5; color:#C62828; border:1px solid #FFCDD2;"
              onclick="document.getElementById('deleteModal').style.display='flex'">
              🗑️ Delete My Account
            </button>
          </div>

      </div>
    </div>
  </div>

  <div id="deleteModal"
    style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999;
            align-items:center; justify-content:center; padding:1rem;">
    <div style="background:#fff; border-radius:var(--radius-lg); padding:2rem; max-width:420px; width:100%;">
      <h3 style="font-size:1.1rem; font-weight:700; color:#C62828; margin-bottom:.75rem;">⚠️ Delete Account</h3>
      <p style="font-size:.875rem; color:var(--text-muted); margin-bottom:1.25rem;">
        This will permanently delete your account. Type your password to confirm.
      </p>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="section" value="delete">
        <div class="form-group">
          <input type="password" name="delete_password" class="form-input"
            placeholder="Your password" required autofocus>
        </div>
        <div style="display:flex; gap:.75rem; justify-content:flex-end; margin-top:1rem;">
          <button type="button" class="btn btn--outline-dark"
            onclick="document.getElementById('deleteModal').style.display='none'">Cancel</button>
          <button type="submit" class="btn btn--danger">🗑️ Yes, Delete</button>
        </div>
      </form>
    </div>
  </div>

  <style>
    .account-card {
      background: #fff;
      border: 1px solid var(--border);
      border-radius: var(--radius-lg);
      padding: 1.5rem;
    }

    .account-card__title {
      font-size: 1rem;
      font-weight: 700;
      color: var(--primary);
      margin-bottom: 1.25rem;
      padding-bottom: .75rem;
      border-bottom: 1px solid var(--border);
    }

    .form-grid-2 {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 1rem;
    }

    .form-group {
      margin-bottom: 1rem;
    }

    .form-group:last-of-type {
      margin-bottom: 0;
    }

    .form-label {
      display: block;
      font-size: .82rem;
      font-weight: 600;
      margin-bottom: .35rem;
      color: var(--text);
    }

    .form-input,
    .form-select {
      width: 100%;
      padding: .6rem .85rem;
      border: 1.5px solid var(--border);
      border-radius: var(--radius);
      font-size: .9rem;
      color: var(--text);
      background: #fff;
      transition: border-color .2s;
      box-sizing: border-box;
    }

    .form-input:focus,
    .form-select:focus {
      outline: none;
      border-color: var(--primary);
    }

    @media (max-width: 680px) {
      .container>div[style*="grid-template-columns:220px"] {
        grid-template-columns: 1fr !important;
      }

      .form-grid-2 {
        grid-template-columns: 1fr;
      }
    }
  </style>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/js/intlTelInput.min.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const phoneInputField = document.querySelector("#phone");
      const fullPhoneInput = document.querySelector("#full_phone");
      const profileForm = document.querySelector("#profileForm");

      const phoneInputInit = window.intlTelInput(phoneInputField, {
        initialCountry: "auto",
        geoIpLookup: function(callback) {
          fetch("https://ipapi.co/json").then(res => res.json()).then(data => callback(data.country_code)).catch(() => callback("ke"));
        },
        preferredCountries: ["ke", "ug", "tz", "rw", "za", "ng"],
        utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/18.2.1/js/utils.js",
      });

      profileForm.addEventListener("submit", function() {
        fullPhoneInput.value = phoneInputInit.getNumber();
      });
    });

    function togglePwd(id) {
      const el = document.getElementById(id);
      el.type = el.type === 'password' ? 'text' : 'password';
    }

    function checkPwdStrength(val) {
      const bar = document.getElementById('pwdStrengthFill');
      const label = document.getElementById('pwdStrengthLabel');
      let score = 0;
      if (val.length >= 8) score++;
      if (val.length >= 12) score++;
      if (/[A-Z]/.test(val)) score++;
      if (/[0-9]/.test(val)) score++;
      if (/[^A-Za-z0-9]/.test(val)) score++;
      const pct = (score / 5) * 100;
      const colors = ['#C62828', '#E65100', '#F9A825', '#2E7D32', '#1B5E20'];
      const labels = ['Very weak', 'Weak', 'Fair', 'Strong', 'Very strong'];
      bar.style.width = pct + '%';
      bar.style.background = colors[score - 1] || '#ccc';
      label.textContent = labels[score - 1] || '';
      label.style.color = colors[score - 1] || 'var(--text-muted)';
    }

    function previewAndUploadAvatar(input) {
      if (!input.files[0]) return;
      const reader = new FileReader();
      reader.onload = e => {
        const preview = document.getElementById('avatarPreview');
        if (preview.tagName === 'IMG') {
          preview.src = e.target.result;
        } else {
          // Replace div with img
          const img = document.createElement('img');
          img.id = 'avatarPreview';
          img.src = e.target.result;
          img.style.cssText = 'width:88px;height:88px;border-radius:99px;object-fit:cover;border:3px solid var(--primary);';
          preview.replaceWith(img);
        }
      };
      reader.readAsDataURL(input.files[0]);
      // Auto-submit avatar form
      document.getElementById('avatarForm').submit();
    }

    // Scroll to section on hash change
    document.querySelectorAll('a[href^="#"]').forEach(a => {
      a.addEventListener('click', e => {
        const target = document.querySelector(a.getAttribute('href'));
        if (target) {
          e.preventDefault();
          target.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
          });
        }
      });
    });
  </script>

  <?php require_once __DIR__ . '/../includes/footer.php'; ?>