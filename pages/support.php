<?php
// pages/support.php — Customer Support & Help Center
require_once __DIR__ . '/../includes/bootstrap.php';

$pageTitle = ('Support');
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();
  $name    = trim($_POST['name']    ?? '');
  $email   = trim($_POST['email']   ?? '');
  $subject = trim($_POST['subject'] ?? '');
  $message = trim($_POST['message'] ?? '');
  $type    = $_POST['type'] ?? 'general';

  if (!$name || !$email || !$message) {
    $error = ('Error');
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $error = ('Error');
  } else {
    try {
      $db = getDB();
      $db->prepare("
                INSERT INTO support_tickets (user_id, name, email, type, subject, message, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'open', NOW())
            ")->execute([
        $_SESSION['user_id'] ?? null,
        $name,
        $email,
        $type,
        $subject,
        $message
      ]);
    } catch (Exception $e) {
    }
    $success = ('Success');
  }
}

$user = currentUser();
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="max-width:900px; padding-top:2rem; padding-bottom:4rem;">

  <div style="text-align:center; margin-bottom:2.5rem;">
    <div style="font-size:3rem; margin-bottom:.5rem;">🛟</div>
    <h1 style="font-size:1.75rem; font-weight:800; color:var(--primary);"><?= ('How can we help?') ?></h1>
    <p style="color:var(--text-muted); font-size:.95rem;"><?= ('Contact Support') ?></p>
  </div>

  <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:1rem; margin-bottom:2.5rem;">
    <?php
    $topics = [
      ['🛒', 'Orders', 'Track orders, delivery estimates', 'http://localhost/ecomart/pages/orders.php'],
      ['💳', 'Payments Settings', 'M-Pesa, card payments, refunds', 'http://localhost/ecomart/pages/payment-settings.php'],
      ['🏪', 'Seller Dashboard', 'Become a seller, list products', 'http://localhost/ecomart/pages/register.php'],
      ['🔄', 'Returns', 'Return policy, refunds', 'http://localhost/ecomart/pages/orders.php'],
      ['👤', 'Profile', 'Password, settings, notifications', 'http://localhost/ecomart/pages/account.php'],
      ['🌿', 'Eco Score', 'Eco scores, certifications', 'http://localhost/ecomart/pages/eco-filter.php'],
    ];
    foreach ($topics as [$icon, $title, $desc, $link]): ?>
      <a href="<?= $link ?>" style="background:#fff; border:1px solid var(--border); border-radius:var(--radius-lg); padding:1.25rem; text-decoration:none; color:var(--text); transition:.2s;" onmouseover="this.style.borderColor='var(--primary)'; this.style.background='#F1F8E9'" onmouseout="this.style.borderColor='var(--border)'; this.style.background='#fff'">
        <div style="font-size:1.75rem; margin-bottom:.5rem;"><?= $icon ?></div>
        <strong style="display:block; font-size:.9rem; margin-bottom:.25rem;"><?= ($title) ?></strong>
        <span style="font-size:.78rem; color:var(--text-muted);"><?= ($desc) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; align-items:start;">
    <div>
      <h2 style="font-size:1.1rem; font-weight:700; color:var(--primary); margin-bottom:1rem;">❓ FAQ</h2>
      <?php
      $faqs = [
        'orders-faq' => ['Orders', [
          ['How do I track my order?', 'Go to My Account → Orders to see real-time status.'],
          ['How long does delivery take?', 'Same city: 0–1 day (KSh 100). Same county: 1–2 days (KSh 150). Nationwide: 3–6 days (KSh 400). International: 7–14 days (KSh 800). Free delivery on orders over KSh 5,000.'],
          ['Can I cancel my order?', 'Orders can be cancelled within 1 hour of placement if they haven\'t been processed yet. Contact support immediately.'],
          ['What if my order is delayed?', 'If your order is delayed beyond the estimated delivery time, please contact support with your order details. We will investigate and provide updates as soon as possible.'],
        ]],
        'payments-faq' => ['Payment Settings', [['What payment methods are accepted?', 'We accept M-Pesa, Airtel Money, Visa/Mastercard, PayPal, and Cash on Delivery.']]],
        'selling-faq' => ['Seller Dashboard', [['How do I become a seller?', 'Click "Become a Seller" in the footer.']]],
        'returns-faq' => ['Returns', [['What is the return policy?', 'Items can be returned within 7 days of delivery.']]],
        'account-faq' => ['Profile', [['How do I reset my password?', 'Go to My Account → Password section.']]],
        'eco-faq' => ['Eco Score', [['What is the Eco Score?', 'The Eco Score (0–100) rates how sustainable a product is.']]],
      ];
      foreach ($faqs as $id => [$section, $questions]): ?>
        <div id="<?= $id ?>" style="margin-bottom:1.5rem; scroll-margin-top:100px;">
          <h3 style="font-size:.85rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; letter-spacing:.05em; margin-bottom:.75rem; padding-bottom:.4rem; border-bottom:1px solid var(--border);"><?= ($section) ?></h3>
          <?php foreach ($questions as [$q, $a]): ?>
            <details style="margin-bottom:.5rem; background:#fff; border:1px solid var(--border); border-radius:var(--radius); overflow:hidden;">
              <summary style="padding:.75rem 1rem; cursor:pointer; font-size:.875rem; font-weight:600; list-style:none; display:flex; justify-content:space-between; align-items:center;">
                <?= ($q) ?> <span style="color:var(--text-muted); font-size:1rem;">+</span>
              </summary>
              <div style="padding:.75rem 1rem; font-size:.85rem; color:var(--text-muted); border-top:1px solid var(--border); background:#FAFAFA;"><?= ($a) ?></div>
            </details>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <div>
      <div style="background:#fff; border:1px solid var(--border); border-radius:var(--radius-lg); padding:1.5rem; position:sticky; top:1rem;">
        <h2 style="font-size:1.1rem; font-weight:700; color:var(--primary); margin-bottom:1.25rem; padding-bottom:.75rem; border-bottom:1px solid var(--border);">💬 <?= ('Contact Support') ?></h2>
        <?php if ($success): ?><div style="background:#E8F5E9; border:1px solid #A5D6A7; border-radius:var(--radius); padding:1rem; margin-bottom:1rem; font-size:.875rem; color:#1B5E20;">✅ <?= e($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div style="background:#FFEBEE; border:1px solid #FFCDD2; border-radius:var(--radius); padding:1rem; margin-bottom:1rem; font-size:.875rem; color:#B71C1C;">❌ <?= e($error) ?></div><?php endif; ?>

        <form method="POST">
          <?= csrfField() ?>
          <div style="margin-bottom:1rem;">
            <label style="display:block; font-size:.82rem; font-weight:600; margin-bottom:.35rem;">Issue Type</label>
            <select name="type" style="width:100%; padding:.6rem .85rem; border:1.5px solid var(--border); border-radius:var(--radius); font-size:.875rem; background:#fff;">
              <option value="general">General</option>
              <option value="order">Order</option>
            </select>
          </div>
          <div style="margin-bottom:1rem;">
            <label style="display:block; font-size:.82rem; font-weight:600; margin-bottom:.35rem;"><?= ('Full Name') ?> *</label>
            <input type="text" name="name" required value="<?= e($user['name'] ?? '') ?>" style="width:100%; padding:.6rem .85rem; border:1.5px solid var(--border); border-radius:var(--radius); font-size:.875rem; box-sizing:border-box;">
          </div>
          <div style="margin-bottom:1rem;">
            <label style="display:block; font-size:.82rem; font-weight:600; margin-bottom:.35rem;"><?= ('Email Address') ?> *</label>
            <input type="email" name="email" required value="<?= e($user['email'] ?? '') ?>" style="width:100%; padding:.6rem .85rem; border:1.5px solid var(--border); border-radius:var(--radius); font-size:.875rem; box-sizing:border-box;">
          </div>
          <div style="margin-bottom:1.25rem;">
            <label style="display:block; font-size:.82rem; font-weight:600; margin-bottom:.35rem;">Message *</label>
            <textarea name="message" required rows="5" style="width:100%; padding:.6rem .85rem; border:1.5px solid var(--border); border-radius:var(--radius); font-size:.875rem; resize:vertical; box-sizing:border-box;"></textarea>
          </div>
          <button type="submit" class="btn btn--primary btn--full">📨 <?= ('Send Message') ?></button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>