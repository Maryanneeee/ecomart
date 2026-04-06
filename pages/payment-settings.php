<?php
// pages/payment-settings.php — User & Seller Payment Preferences
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'] ?? 'buyer';

$success = '';
$error = '';

$availableMethods = [
  'mpesa'  => '📱 M-Pesa',
  'airtel' => '📱 Airtel Money',
  'card'   => '💳 Credit / Debit Card',
  'cod'    => '💵 Cash on Delivery'
];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();

  $preferred = $_POST['preferred_payment'] ?? null;

  // 1. SAVE TO COOKIE: This ensures the Checkout page can instantly read it!
  if ($preferred) {
    setcookie('preferred_payment', $preferred, time() + (86400 * 30), "/");
    $_COOKIE['preferred_payment'] = $preferred; // Update memory for current page load
  }

  // 2. Process Seller/Admin accepted payments
  $acceptedJson = '[]';
  if (in_array($userRole, ['seller', 'admin'])) {
    $accepted = $_POST['accepted_payments'] ?? [];
    $acceptedJson = json_encode($accepted);
  }

  // 3. SAVE TO DATABASE
  try {
    if (in_array($userRole, ['seller', 'admin'])) {
      $stmt = $db->prepare("UPDATE users SET preferred_payment = ?, accepted_payments = ? WHERE id = ?");
      $stmt->execute([$preferred, $acceptedJson, $userId]);
    } else {
      $stmt = $db->prepare("UPDATE users SET preferred_payment = ? WHERE id = ?");
      $stmt->execute([$preferred, $userId]);
    }
    $success = 'Payment settings updated successfully!';
  } catch (Exception $e) {
    // If they haven't run the SQL command to add the columns yet, the Cookie still saves the day for checkout!
    $error = 'Database error: Ensure payment columns exist. (Note: Your checkout preference was still saved to your browser successfully!)';
  }
}

// Fetch current user settings
try {
  $stmt = $db->prepare("SELECT preferred_payment, accepted_payments FROM users WHERE id = ?");
  $stmt->execute([$userId]);
  $userSettings = $stmt->fetch();
} catch (Exception $e) {
  $userSettings = ['preferred_payment' => '', 'accepted_payments' => '[]'];
}

// Use Cookie as a fallback if the database column is empty
$currentPreferred = $_COOKIE['preferred_payment'] ?? ($userSettings['preferred_payment'] ?? 'mpesa');
$currentAccepted  = json_decode($userSettings['accepted_payments'] ?? '[]', true) ?: [];

$pageTitle = 'Payment Settings';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="max-width:800px; padding-top:2rem; padding-bottom:4rem;">

  <div style="margin-bottom:2rem;">
    <h1 style="font-size:1.75rem; font-weight:800; color:var(--primary); display:flex; align-items:center; gap:10px;">
      ⚙️ <?= ('Payment Settings') ?>
    </h1>
    <p style="color:var(--text-muted); font-size:.95rem; margin-top:.2rem;">
      <?= ('Manage how you pay for orders and how you receive funds.') ?>
    </p>
  </div>

  <?php if ($success): ?>
    <div style="background:#E8F5E9; border:1px solid #A5D6A7; border-radius:var(--radius); padding:1rem; margin-bottom:1.5rem; color:#1B5E20; font-weight:600;">
      ✅ <?= e($success) ?>
    </div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div style="background:#FFEBEE; border:1px solid #FFCDD2; border-radius:var(--radius); padding:1rem; margin-bottom:1.5rem; color:#B71C1C; font-weight:600;">
      ⚠️ <?= e($error) ?>
    </div>
  <?php endif; ?>

  <form method="POST" action="">
    <?= csrfField() ?>

    <div style="background:#fff; border:1px solid var(--border); border-radius:var(--radius-lg); padding:2rem; margin-bottom:1.5rem; box-shadow:0 2px 10px rgba(0,0,0,.03);">
      <h2 style="font-size:1.2rem; font-weight:700; color:var(--text); margin-bottom:1rem; border-bottom:1px solid var(--border); padding-bottom:.5rem;">
        🛒 <?= ('Preferred Checkout Method') ?>
      </h2>
      <p style="font-size:.85rem; color:var(--text-muted); margin-bottom:1.5rem;">
        <?= ('Select the payment method you use most often. We will pre-select this for you at checkout to save you time.') ?>
      </p>

      <div style="display:flex; flex-direction:column; gap:1rem;">
        <?php foreach ($availableMethods as $key => $label): ?>
          <label style="display:flex; align-items:center; gap:1rem; padding:1rem; border:1px solid <?= $currentPreferred === $key ? 'var(--primary)' : 'var(--border)' ?>; border-radius:var(--radius); cursor:pointer; background:<?= $currentPreferred === $key ? '#F0FDF4' : '#fff' ?>; transition:all 0.2s;">
            <input type="radio" name="preferred_payment" value="<?= $key ?>" <?= $currentPreferred === $key ? 'checked' : '' ?> style="width:18px; height:18px; accent-color:var(--primary);">
            <span style="font-weight:600; font-size:.95rem;"><?= $label ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if (in_array($userRole, ['seller', 'admin'])): ?>
      <div style="background:#F8FAFC; border:1px solid #CBD5E1; border-radius:var(--radius-lg); padding:2rem; margin-bottom:1.5rem;">
        <div style="display:inline-block; background:#1E293B; color:#fff; font-size:.75rem; font-weight:700; padding:.2rem .6rem; border-radius:99px; margin-bottom:.5rem;">
          🏪 Seller Settings
        </div>
        <h2 style="font-size:1.2rem; font-weight:700; color:var(--text); margin-bottom:1rem; border-bottom:1px solid #CBD5E1; padding-bottom:.5rem;">
          <?= ('Accepted Payment Methods') ?>
        </h2>
        <p style="font-size:.85rem; color:var(--text-muted); margin-bottom:1.5rem;">
          <?= ('Select which payment methods you are willing to accept from buyers. If unchecked, buyers will not be able to use that method when purchasing your items.') ?>
        </p>

        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:1rem;">
          <?php foreach ($availableMethods as $key => $label): ?>
            <label style="display:flex; align-items:center; gap:.75rem; padding:.8rem 1rem; background:#fff; border:1px solid var(--border); border-radius:var(--radius); cursor:pointer;">
              <input type="checkbox" name="accepted_payments[]" value="<?= $key ?>" <?= in_array($key, $currentAccepted) ? 'checked' : '' ?> style="width:16px; height:16px; accent-color:var(--primary);">
              <span style="font-weight:600; font-size:.9rem;"><?= $label ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div style="text-align:right;">
      <button type="submit" class="btn btn--primary btn--lg" style="padding:1rem 2.5rem; font-size:1.05rem;">
        💾 <?= ('Save Settings') ?>
      </button>
    </div>
  </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>