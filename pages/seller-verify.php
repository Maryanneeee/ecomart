<?php
// pages/seller-verify.php — Demo Mode Verification
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];

$stmt = $db->prepare("SELECT * FROM seller_verifications WHERE user_id = ?");
$stmt->execute([$userId]);
$application = $stmt->fetch();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();

  $businessName  = trim($_POST['business_name']       ?? '');
  $businessType  = $_POST['business_type']             ?? 'individual';
  $nationalIdNum = trim($_POST['national_id_number']   ?? '');
  $mpesaNumber   = trim($_POST['mpesa_number']         ?? '');
  $businessLoc   = trim($_POST['business_location']    ?? '');
  $websiteUrl    = trim($_POST['website_url']          ?? '');

  if (!$businessName)  $errors['business_name']      = 'Business name is required.';
  if (!$nationalIdNum) $errors['national_id_number']  = 'ID number is required (any value accepted in demo).';
  if (!$businessLoc)   $errors['business_location']   = 'Business location is required.';

  // ── Document uploads: demo mode accepts anything ──────────
  $uploadDir = __DIR__ . '/../assets/images/verification/';
  if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

  $savedDocs = [];
  foreach (['doc_national_id', 'doc_business_permit', 'doc_selfie'] as $field) {
    if (!empty($_FILES[$field]['tmp_name']) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
      $ext      = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION)) ?: 'bin';
      $filename = 'demo_' . $userId . '_' . $field . '_' . time() . '.' . $ext;
      if (move_uploaded_file($_FILES[$field]['tmp_name'], $uploadDir . $filename)) {
        $savedDocs[$field] = $filename;
      }
    } elseif ($application && !empty($application[$field])) {
      $savedDocs[$field] = $application[$field]; // keep existing
    } else {
      // Auto-create placeholder so field is never null
      $filename = 'placeholder_' . $userId . '_' . $field . '.txt';
      file_put_contents($uploadDir . $filename, "[Demo] Placeholder for {$field}");
      $savedDocs[$field] = $filename;
    }
  }

  if (empty($errors)) {
    $data = [
      $businessName,
      $businessType,
      $nationalIdNum,
      $mpesaNumber ?: null,
      $businessLoc,
      $websiteUrl ?: null,
      $savedDocs['doc_national_id']     ?? null,
      $savedDocs['doc_business_permit'] ?? null,
      $savedDocs['doc_selfie']          ?? null,
      $userId,
    ];

    if ($application) {
      $db->prepare("
                UPDATE seller_verifications SET
                    business_name=?, business_type=?, national_id_number=?,
                    mpesa_number=?, business_location=?, website_url=?,
                    doc_national_id=?, doc_business_permit=?, doc_selfie=?,
                    status='pending', rejection_reason=NULL, submitted_at=NOW()
                WHERE user_id=?
            ")->execute($data);
    } else {
      $db->prepare("
                INSERT INTO seller_verifications
                    (business_name, business_type, national_id_number, mpesa_number,
                     business_location, website_url, doc_national_id, doc_business_permit, doc_selfie, user_id)
                VALUES (?,?,?,?,?,?,?,?,?,?)
            ")->execute($data);
    }

    // Upgrade role to seller if still customer
    if ($_SESSION['user_role'] === 'customer') {
      $db->prepare("UPDATE users SET role='seller' WHERE id=?")->execute([$userId]);
      $_SESSION['user_role'] = 'seller';
    }

    flashSuccess('Application submitted! Go to Admin → Verify Queue to approve it.');
    redirect('pages/seller-verify.php');
  }

  $stmt->execute([$userId]);
  $application = $stmt->fetch();
}

$pageTitle = 'Seller Verification';
require_once __DIR__ . '/../includes/header.php';

$statusConfig = [
  'pending'  => [
    'bg' => '#FFF8E1',
    'border' => '#F9A825',
    'color' => '#E65100',
    'icon' => '⏳',
    'label' => 'Pending Review',
    'msg' => 'Your application is queued. Go to Admin → Verify Queue to approve it and see the badge appear.'
  ],
  'approved' => [
    'bg' => '#E8F5E9',
    'border' => '#2E7D32',
    'color' => '#1B5E20',
    'icon' => '✅',
    'label' => 'Approved',
    'msg' => 'You are a Verified Seller! The blue badge is now live on all your products.'
  ],
  'rejected' => [
    'bg' => '#FFEBEE',
    'border' => '#C62828',
    'color' => '#B71C1C',
    'icon' => '❌',
    'label' => 'Rejected',
    'msg' => 'See reason below and resubmit.'
  ],
  'suspended' => [
    'bg' => '#F3E5F5',
    'border' => '#7B1FA2',
    'color' => '#4A148C',
    'icon' => '⚠️',
    'label' => 'Suspended',
    'msg' => 'Contact support.'
  ],
];
?>

<div class="container" style="max-width:700px; padding-top:2rem; padding-bottom:4rem;">
</div>

<!-- Heading -->
<div style="text-align:center; margin-bottom:2rem;">
  <div style="font-size:2.5rem; margin-bottom:.5rem;">🏅</div>
  <h1 style="font-size:1.6rem; font-weight:800; color:var(--primary); margin-bottom:.4rem;">Become a Verified Seller</h1>
  <p style="color:var(--text-muted); font-size:.9rem; max-width:460px; margin:0 auto;">
    Submit your details. Once approved, a <strong style="color:#1565C0;">🔵 Verified Seller</strong> badge appears on all your products.
  </p>
</div>

<!-- Benefits -->
<div style="display:grid; grid-template-columns:repeat(3,1fr); gap:.85rem; margin-bottom:2rem;">
  <?php foreach ([['🔵', 'Verified Badge', 'Blue checkmark on all products'], ['📈', 'Higher Ranking', 'Ranked above unverified sellers'], ['🛡️', 'Buyer Trust', 'Buyers buy 3× more from verified stores']] as [$i, $t, $d]): ?>
    <div style="background:#fff; border-radius:var(--radius-lg); padding:1rem; border:1px solid var(--border); text-align:center;">
      <div style="font-size:1.4rem; margin-bottom:.4rem;"><?= $i ?></div>
      <strong style="display:block; font-size:.82rem; color:var(--primary); margin-bottom:.2rem;"><?= $t ?></strong>
      <p style="font-size:.75rem; color:var(--text-muted); margin:0;"><?= $d ?></p>
    </div>
  <?php endforeach; ?>
</div>

<!-- Status banner -->
<?php if ($application): ?>
  <?php $sc = $statusConfig[$application['status']] ?? $statusConfig['pending']; ?>
  <div style="background:<?= $sc['bg'] ?>; border:1.5px solid <?= $sc['border'] ?>; border-radius:var(--radius-lg); padding:1.25rem 1.5rem; margin-bottom:2rem;">
    <div style="display:flex; gap:.85rem; align-items:flex-start;">
      <span style="font-size:1.5rem;"><?= $sc['icon'] ?></span>
      <div style="flex:1;">
        <strong style="color:<?= $sc['color'] ?>; font-size:1rem;">Status: <?= $sc['label'] ?></strong>
        <p style="font-size:.875rem; color:<?= $sc['color'] ?>; margin:.3rem 0 0;"><?= $sc['msg'] ?></p>

        <?php if ($application['rejection_reason']): ?>
          <p style="margin-top:.5rem; font-size:.82rem; background:rgba(198,40,40,.08); padding:.5rem .75rem; border-radius:var(--radius); color:#B71C1C;">
            <strong>Reason:</strong> <?= e($application['rejection_reason']) ?>
          </p>
        <?php endif; ?>

        <?php if ($application['status'] === 'pending'): ?>
          <div style="margin-top:.85rem; padding:.65rem .9rem; background:rgba(255,255,255,.65); border-radius:var(--radius); font-size:.8rem; color:#444;">
            💡 <strong>Demo shortcut:</strong>
            <a href="<?= url('pages/admin-verify.php') ?>" style="color:var(--primary); font-weight:600; text-decoration:underline;">
              Open Admin → Verify Queue
            </a>
            and click <strong>Approve</strong> to see the badge activate instantly.
          </div>
        <?php endif; ?>

        <?php if ($application['status'] === 'approved'): ?>
          <div style="margin-top:1rem; display:flex; gap:.75rem; flex-wrap:wrap;">
            <a href="<?= url('pages/dashboard.php') ?>" class="btn btn--primary">Go to Dashboard</a>
            <a href="<?= url('pages/search.php') ?>" class="btn btn--outline-dark">View Your Products</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php if ($application['status'] === 'approved'): require_once __DIR__ . '/../includes/footer.php';
    exit;
  endif; ?>
<?php endif; ?>

<!-- Application form -->
<div class="card" style="padding:2rem;">
  <h2 style="font-size:1rem; font-weight:700; color:var(--primary); margin-bottom:1.5rem; padding-bottom:.75rem; border-bottom:1px solid var(--border);">
    <?= $application ? '🔄 Update Application' : '📋 Verification Application' ?>
  </h2>

  <form method="POST" enctype="multipart/form-data" novalidate>
    <?= csrfField() ?>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin-bottom:1rem;">
      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label">Business / Trading Name *</label>
        <input type="text" name="business_name" class="form-input <?= isset($errors['business_name']) ? 'error' : '' ?>"
          value="<?= e($_POST['business_name'] ?? $application['business_name'] ?? '') ?>"
          placeholder="e.g. Amara Crafts">
        <?php if (isset($errors['business_name'])): ?><p class="form-error"><?= e($errors['business_name']) ?></p><?php endif; ?>
      </div>
      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label">Business Type</label>
        <select name="business_type" class="form-select">
          <?php foreach (['individual' => 'Individual Seller', 'registered_business' => 'Registered Business', 'manufacturer' => 'Manufacturer', 'brand' => 'Brand / Label'] as $v => $l): ?>
            <option value="<?= $v ?>" <?= (($_POST['business_type'] ?? $application['business_type'] ?? 'individual') === $v) ? 'selected' : '' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin-bottom:1rem;">
      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label">
          National ID Number *
          <span style="font-size:.7rem; color:#1565C0; background:#E3F2FD; padding:.1rem .4rem; border-radius:3px; margin-left:.3rem;">Demo: any value</span>
        </label>
        <input type="text" name="national_id_number" class="form-input <?= isset($errors['national_id_number']) ? 'error' : '' ?>"
          value="<?= e($_POST['national_id_number'] ?? $application['national_id_number'] ?? '') ?>"
          placeholder="e.g. 12345678">
        <?php if (isset($errors['national_id_number'])): ?><p class="form-error"><?= e($errors['national_id_number']) ?></p><?php endif; ?>
      </div>
      <div class="form-group" style="margin-bottom:0;">
        <label class="form-label">M-Pesa Number <span class="text-muted">(optional)</span></label>
        <input type="text" name="mpesa_number" class="form-input"
          value="<?= e($_POST['mpesa_number'] ?? $application['mpesa_number'] ?? '') ?>"
          placeholder="+254712345678">
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Business Location *</label>
      <input type="text" name="business_location" class="form-input <?= isset($errors['business_location']) ? 'error' : '' ?>"
        value="<?= e($_POST['business_location'] ?? $application['business_location'] ?? '') ?>"
        placeholder="e.g. Tom Mboya Street, Nairobi">
      <?php if (isset($errors['business_location'])): ?><p class="form-error"><?= e($errors['business_location']) ?></p><?php endif; ?>
    </div>

    <div class="form-group">
      <label class="form-label">Website / Social Media <span class="text-muted">(optional)</span></label>
      <input type="text" name="website_url" class="form-input"
        value="<?= e($_POST['website_url'] ?? $application['website_url'] ?? '') ?>"
        placeholder="https:// or Instagram / Facebook link">
    </div>

    <!-- Demo document uploads -->
    <div style="background:#EEF2FF; border:1px dashed #90CAF9; border-radius:var(--radius-lg); padding:1.25rem; margin-bottom:1.25rem;">
      <div style="display:flex; align-items:center; gap:.6rem; margin-bottom:.85rem;">
        <span style="font-size:1.2rem;">🧪</span>
        <div>
          <strong style="font-size:.85rem; color:#1A237E;">Document Uploads — Demo Mode</strong>
          <p style="font-size:.75rem; color:#5C6BC0; margin:.15rem 0 0;">
            Upload any image/PDF, or skip entirely — placeholder files are created automatically.
          </p>
        </div>
      </div>
      <?php foreach (
        [
          ['doc_national_id',     '🪪', 'National ID / Passport Photo'],
          ['doc_business_permit', '📋', 'Business Permit / Certificate'],
          ['doc_selfie',          '🤳', 'Selfie with ID (optional)'],
        ] as [$field, $icon, $label]
      ):
        $has = $application && !empty($application[$field]);
      ?>
        <div style="display:flex; align-items:center; gap:.75rem; margin-bottom:.65rem; flex-wrap:wrap;">
          <span style="font-size:1rem; flex-shrink:0;"><?= $icon ?></span>
          <div style="flex:1; min-width:200px;">
            <p style="font-size:.8rem; font-weight:600; margin:0 0 .2rem; color:var(--text);"><?= $label ?></p>
            <?php if ($has): ?>
              <p style="font-size:.72rem; color:#2E7D32; margin:0 0 .25rem;">✅ File on record — upload again to replace</p>
            <?php endif; ?>
            <input type="file" name="<?= $field ?>" accept="image/*,application/pdf"
              class="form-input" style="padding:.3rem; font-size:.8rem;">
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Declaration -->
    <div style="background:#F8F9FA; border-radius:var(--radius); padding:1rem 1.25rem; margin-bottom:1.5rem; border:1px solid var(--border);">
      <label style="display:flex; align-items:flex-start; gap:.75rem; cursor:pointer; font-size:.875rem; line-height:1.6;">
        <input type="checkbox" name="agree" required style="margin-top:.2rem; flex-shrink:0; width:16px; height:16px;">
        <span>
          I confirm the information above is accurate.
          <strong>In a real deployment</strong>, I would be submitting genuine
          government-issued documents and accepting full legal responsibility for the
          authenticity of my products.
        </span>
      </label>
    </div>

    <button type="submit" class="btn btn--secondary btn--full btn--lg">
      🏅 Submit Verification Application
    </button>
  </form>
</div>

<!-- How it works walkthrough -->
<div style="margin-top:1.75rem; background:#fff; border-radius:var(--radius-lg); padding:1.5rem; border:1px solid var(--border);">
  <h3 style="font-size:.9rem; font-weight:700; color:var(--primary); margin-bottom:1rem;">🔄 Applicationwalkthrough — full trust flow</h3>
  <div style="display:flex; flex-direction:column; gap:.75rem;">
    <?php foreach (
      [
        ['1', 'Submit this form',              'Status becomes: ⏳ Pending Review'],
        ['2', 'Open Admin → Verify Queue',     'Dashboard sidebar → 🔐 Verify Queue'],
        ['3', 'Click Approve',                 '🔵 Verified Seller badge activates instantly on all products'],
        ['4', 'Upload product proof',          'Dashboard → 📄 Proof button on each product row'],
        ['5', 'AI analyses the proof doc',     'Instant verdict: ✅ Verified / 🔍 Needs Review / 🚨 Suspicious'],
        ['6', 'Buyer sees trust badges',       '3 trust layers shown on every product page'],
      ] as [$n, $s, $d]
    ): ?>
      <div style="display:flex; align-items:flex-start; gap:.85rem;">
        <div style="width:24px; height:24px; background:var(--primary); color:#fff; border-radius:99px; display:flex; align-items:center; justify-content:center; font-size:.75rem; font-weight:800; flex-shrink:0; margin-top:.1rem;"><?= $n ?></div>
        <div>
          <strong style="font-size:.875rem;"><?= $s ?></strong>
          <p style="font-size:.78rem; color:var(--text-muted); margin:.1rem 0 0;"><?= $d ?></p>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>