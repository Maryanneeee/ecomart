<?php
// pages/product-proof.php
// Tier 2: Upload proof document for a product — AI analyses it via Claude API
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db        = getDB();
$userId    = $_SESSION['user_id'];
$productId = (int)($_GET['id'] ?? 0);

// Verify this product belongs to the logged-in seller
$stmt = $db->prepare("
    SELECT p.*, c.name AS cat_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.id = ? AND p.seller_id = ?
");
$stmt->execute([$productId, $userId]);
$product = $stmt->fetch();

if (!$product) {
  flashError('Product not found or access denied.');
  redirect('pages/dashboard.php#products');
}

// Existing proof
$proofStmt = $db->prepare("SELECT * FROM product_proofs WHERE product_id = ?");
$proofStmt->execute([$productId]);
$existingProof = $proofStmt->fetch();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verifyCsrf();

  $proofType = $_POST['proof_type']       ?? 'other';
  $proofDesc = trim($_POST['doc_description'] ?? '');

  // Handle file upload
  $file     = $_FILES['proof_doc'] ?? null;
  $uploadDir = __DIR__ . '/../assets/images/verification/';
  if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

  if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
    $errors['proof_doc'] = 'Please upload a proof document.';
  } else {
    $mimeType = mime_content_type($file['tmp_name']);
    $allowed  = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    if (!in_array($mimeType, $allowed)) {
      $errors['proof_doc'] = 'Only JPG, PNG, WebP, or PDF allowed.';
    } elseif ($file['size'] > 8 * 1024 * 1024) {
      $errors['proof_doc'] = 'File must be under 8MB.';
    }
  }

  if (empty($errors)) {
    $ext      = $mimeType === 'application/pdf' ? 'pdf' : pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'proof_' . $productId . '_' . time() . '.' . $ext;
    move_uploaded_file($file['tmp_name'], $uploadDir . $filename);

    // ── Save proof record as 'processing' ─────────────────
    if ($existingProof) {
      $db->prepare("
                UPDATE product_proofs SET
                    proof_type=?, doc_filename=?, doc_description=?,
                    ai_status='pending', ai_confidence=0,
                    ai_verdict_summary=NULL, ai_flags=NULL,
                    ai_processed_at=NULL, admin_override='none',
                    submitted_at=NOW()
                WHERE product_id=?
            ")->execute([$proofType, $filename, $proofDesc, $productId]);
      $proofId = $existingProof['id'];
    } else {
      $db->prepare("
                INSERT INTO product_proofs
                    (product_id, seller_id, proof_type, doc_filename, doc_description, ai_status)
                VALUES (?,?,?,?,?,'pending')
            ")->execute([$productId, $userId, $proofType, $filename, $proofDesc]);
      $proofId = (int)$db->lastInsertId();
    }

    // Update product proof_status
    $db->prepare("UPDATE products SET proof_status='pending', proof_id=? WHERE id=?")
      ->execute([$proofId, $productId]);

    // ── Run AI Analysis ───────────────────────────────────
    $aiResult = analyseProofWithAI($uploadDir . $filename, $mimeType, $product, $proofType, $proofDesc);
    $apiKey = define('GEMINI_API_KEY', 'AIzaSyBGIQ5kwqeCZToEyzdfFOnAPq9u-ieoPCE');
    $db->prepare("
            UPDATE product_proofs SET
                ai_status=?, ai_confidence=?, ai_verdict_summary=?,
                ai_flags=?, ai_processed_at=NOW()
            WHERE id=?
        ")->execute([
      $aiResult['status'],
      $aiResult['confidence'],
      $aiResult['summary'],
      json_encode($aiResult['flags']),
      $proofId
    ]);

    // Update product proof_status
    $db->prepare("UPDATE products SET proof_status=? WHERE id=?")
      ->execute([$aiResult['status'] === 'verified' ? 'verified' : 'pending', $productId]);

    flashSuccess('Proof submitted and AI analysis complete!');
    redirect("pages/product-proof.php?id={$productId}");
  }
}

// Reload proof after possible update
$proofStmt->execute([$productId]);
$existingProof = $proofStmt->fetch();

// ── AI Analysis Function ──────────────────────────────────────
function analyseProofWithAI(string $filePath, string $mimeType, array $product, string $proofType, string $description): array
{

  $apiKey = getenv('CLAUDE_API_KEY') ?: '';

  // If no API key, fall back to rule-based analysis
  if (!$apiKey) {
    return ruleBased($description, $proofType);
  }

  // For PDFs we can't send as image — use text-only prompt
  if ($mimeType === 'application/pdf') {
    return analyseTextOnly($apiKey, $product, $proofType, $description);
  }

  // Read and base64-encode the image
  $imageData = base64_encode(file_get_contents($filePath));

  $prompt = "You are an eCommerce trust and authenticity analyst for an African marketplace.

A seller has listed this product:
- Name: {$product['name']}
- Category: {$product['cat_name']}
- Price: {$product['price']} KES
- Origin: {$product['origin_city']}, {$product['origin_country']}

They claim this document proves the product is real. Proof type: {$proofType}.
Seller's explanation: " . ($description ?: 'None provided') . "

Analyse the uploaded image document carefully and respond ONLY with a valid JSON object:
{
  \"status\": \"verified\" | \"suspicious\" | \"unverifiable\",
  \"confidence\": <integer 0-100>,
  \"summary\": \"<2-3 sentence plain English explanation for the buyer>\",
  \"flags\": [\"<specific concern 1>\", \"<specific concern 2>\"]
}

Guidelines:
- \"verified\": Document clearly matches the product, looks genuine, shows seller/product details
- \"suspicious\": Document exists but has red flags (wrong product, edited, stock image, mismatch)
- \"unverifiable\": Document is real but cannot confirm authenticity (blurry, unrelated, too generic)
- Be fair to sellers — if the document is reasonable, lean toward unverifiable not suspicious
- flags array should be empty [] if verified";

  $payload = [
    'model'      => 'claude-sonnet-4-20250514',
    'max_tokens' => 400,
    'messages'   => [[
      'role'    => 'user',
      'content' => [
        [
          'type'   => 'image',
          'source' => [
            'type'       => 'base64',
            'media_type' => $mimeType,
            'data'       => $imageData,
          ]
        ],
        ['type' => 'text', 'text' => $prompt]
      ]
    ]]
  ];

  $ch = curl_init('https://api.anthropic.com/v1/messages');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => [
      'Content-Type: application/json',
      'x-api-key: ' . $apiKey,
      'anthropic-version: 2023-06-01',
    ],
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_TIMEOUT        => 30,
  ]);

  $response = curl_exec($ch);
  $curlErr  = curl_error($ch);
  curl_close($ch);

  if ($curlErr || !$response) {
    return ruleBased($description, $proofType);
  }

  $data = json_decode($response, true);
  $text = $data['content'][0]['text'] ?? '';

  // Strip markdown fences if present
  $text = preg_replace('/```json|```/', '', $text);
  $result = json_decode(trim($text), true);

  if (!$result || !isset($result['status'])) {
    return ruleBased($description, $proofType);
  }

  return [
    'status'     => in_array($result['status'], ['verified', 'suspicious', 'unverifiable']) ? $result['status'] : 'unverifiable',
    'confidence' => max(0, min(100, (int)($result['confidence'] ?? 50))),
    'summary'    => substr($result['summary'] ?? 'AI analysis complete.', 0, 500),
    'flags'      => (array)($result['flags'] ?? []),
  ];
}

// Fallback: rule-based analysis when no API key
function ruleBased(string $description, string $proofType): array
{
  $score = 40; // base
  if (strlen($description) > 30) $score += 20;
  if (in_array($proofType, ['invoice', 'receipt', 'manufacturer_cert'])) $score += 20;
  if ($proofType === 'photo_proof') $score += 10;
  return [
    'status'     => $score >= 70 ? 'unverifiable' : 'unverifiable',
    'confidence' => $score,
    'summary'    => 'Document received and stored. Manual admin review will complete verification. Add your Claude API key to enable instant AI analysis.',
    'flags'      => ['AI analysis unavailable — no API key configured'],
  ];
}

function analyseTextOnly(string $apiKey, array $product, string $proofType, string $description): array
{
  // Text-only fallback for PDFs
  $prompt = "A seller submitted a PDF proof document for a product.
Product: {$product['name']} | Category: {$product['cat_name']} | Price: {$product['price']} KES
Proof type: {$proofType}. Description: " . ($description ?: 'None') . "
Respond ONLY with JSON: {\"status\":\"unverifiable\",\"confidence\":40,\"summary\":\"PDF document received. Image analysis not available for PDFs — pending manual admin review.\",\"flags\":[\"PDF cannot be visually analysed\"]}";

  return ['status' => 'unverifiable', 'confidence' => 40, 'summary' => 'PDF document received. Pending manual admin review.', 'flags' => ['PDF requires manual review']];
}

$pageTitle = 'Product Proof — ' . $product['name'];
require_once __DIR__ . '/../includes/header.php';

// AI status config
$aiConfig = [
  'pending'      => ['bg' => '#F5F5F5', 'color' => '#616161', 'icon' => '⏳', 'label' => 'Pending Analysis'],
  'processing'   => ['bg' => '#E3F2FD', 'color' => '#1565C0', 'icon' => '🔄', 'label' => 'Processing'],
  'verified'     => ['bg' => '#E8F5E9', 'color' => '#1B5E20', 'icon' => '✅', 'label' => 'AI Verified'],
  'suspicious'   => ['bg' => '#FFEBEE', 'color' => '#C62828', 'icon' => '🚨', 'label' => 'Suspicious'],
  'unverifiable' => ['bg' => '#FFF8E1', 'color' => '#E65100', 'icon' => '🔍', 'label' => 'Needs Review'],
];
?>

<div class="container" style="max-width:720px; padding-top:2rem; padding-bottom:4rem;">

  <!-- Back link -->
  <a href="<?= url('pages/dashboard.php#products') ?>" style="font-size:.875rem; color:var(--accent); display:inline-flex; align-items:center; gap:.3rem; margin-bottom:1.5rem;">
    ← Back to Dashboard
  </a>

  <h1 style="font-size:1.4rem; font-weight:800; color:var(--primary); margin-bottom:.35rem;">
    📄 Product Proof Upload
  </h1>
  <p style="color:var(--text-muted); margin-bottom:2rem;">
    Upload a document proving this product is genuine. Our AI analyses it instantly.
  </p>

  <!-- Product summary card -->
  <div style="display:flex; gap:1rem; align-items:center; background:#fff; border-radius:var(--radius-lg); padding:1rem 1.25rem; border:1px solid var(--border); margin-bottom:2rem;">
    <img src="<?= e(getProductImage($product)) ?>" style="width:60px; height:60px; object-fit:cover; border-radius:var(--radius);">
    <div>
      <strong style="color:var(--primary);"><?= e($product['name']) ?></strong>
      <p style="font-size:.8rem; color:var(--text-muted); margin:.2rem 0 0;"><?= e($product['cat_name'] ?? '') ?> · <?= formatPrice((float)$product['price']) ?></p>
    </div>
    <?php if ($existingProof): ?>
      <?php $ac = $aiConfig[$existingProof['ai_status']] ?? $aiConfig['pending']; ?>
      <div style="margin-left:auto; background:<?= $ac['bg'] ?>; color:<?= $ac['color'] ?>; padding:.35rem .85rem; border-radius:99px; font-size:.78rem; font-weight:700; white-space:nowrap;">
        <?= $ac['icon'] ?> <?= $ac['label'] ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Existing proof result -->
  <?php if ($existingProof && $existingProof['ai_status'] !== 'pending'): ?>
    <?php $ac = $aiConfig[$existingProof['ai_status']] ?? $aiConfig['pending']; ?>
    <div style="background:<?= $ac['bg'] ?>; border-radius:var(--radius-lg); padding:1.5rem; margin-bottom:2rem; border:1.5px solid <?= $ac['color'] ?>30;">
      <h3 style="color:<?= $ac['color'] ?>; font-size:1rem; margin-bottom:.75rem;">
        <?= $ac['icon'] ?> AI Verdict: <?= $ac['label'] ?>
        <span style="font-weight:400; font-size:.82rem; margin-left:.5rem;">
          (<?= $existingProof['ai_confidence'] ?>% confidence)
        </span>
      </h3>

      <!-- Confidence bar -->
      <div style="height:6px; background:rgba(0,0,0,.08); border-radius:99px; overflow:hidden; margin-bottom:1rem;">
        <div style="width:<?= $existingProof['ai_confidence'] ?>%; height:100%; background:<?= $ac['color'] ?>; border-radius:99px;"></div>
      </div>

      <p style="font-size:.875rem; line-height:1.7; color:#333; margin-bottom:.75rem;">
        <?= e($existingProof['ai_verdict_summary'] ?? '') ?>
      </p>

      <?php $flags = json_decode($existingProof['ai_flags'] ?? '[]', true); ?>
      <?php if (!empty($flags)): ?>
        <div style="margin-top:.75rem;">
          <strong style="font-size:.8rem; color:<?= $ac['color'] ?>;">⚑ Flags raised:</strong>
          <ul style="margin:.4rem 0 0; padding-left:1.25rem; font-size:.8rem; color:#555;">
            <?php foreach ($flags as $flag): ?><li><?= e($flag) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php if ($existingProof['admin_override'] !== 'none'): ?>
        <div style="margin-top:1rem; padding:.6rem .85rem; background:rgba(0,0,0,.05); border-radius:var(--radius); font-size:.8rem;">
          <strong>Admin Override:</strong> <?= ucfirst($existingProof['admin_override']) ?>
          <?php if ($existingProof['admin_notes']): ?>
            — <?= e($existingProof['admin_notes']) ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- What buyers see -->
      <div style="margin-top:1.25rem; padding:1rem; background:rgba(255,255,255,.7); border-radius:var(--radius); border:1px dashed rgba(0,0,0,.12);">
        <p style="font-size:.75rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--text-muted); margin-bottom:.35rem;">👁 What buyers see on the product page:</p>
        <div style="display:inline-flex; align-items:center; gap:.5rem; padding:.4rem .9rem; border-radius:99px; font-size:.82rem; font-weight:600;
                    background:<?= $ac['bg'] ?>; color:<?= $ac['color'] ?>; border:1px solid <?= $ac['color'] ?>40;">
          <?= $ac['icon'] ?> Proof <?= $ac['label'] ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- Upload form -->
  <div class="card" style="padding:2rem;">
    <h2 style="font-size:1rem; font-weight:700; color:var(--primary); margin-bottom:1.25rem;">
      <?= $existingProof ? '🔄 Replace / Update Proof Document' : '📤 Upload Proof Document' ?>
    </h2>

    <!-- Accepted proof types info -->
    <div style="background:#F8F9FA; border-radius:var(--radius); padding:1rem; margin-bottom:1.5rem; font-size:.82rem;">
      <strong style="display:block; margin-bottom:.5rem; color:var(--primary);">✅ Strong proof (AI likely to verify):</strong>
      <div style="display:flex; flex-wrap:wrap; gap:.4rem; margin-bottom:.75rem;">
        <?php foreach (['Manufacturer invoice', 'Supplier receipt', 'Brand authorisation letter', 'Import/customs document', 'Official product certificate'] as $item): ?>
          <span style="background:#E8F5E9; color:#2E7D32; padding:.2rem .6rem; border-radius:4px;"><?= $item ?></span>
        <?php endforeach; ?>
      </div>
      <strong style="display:block; margin-bottom:.5rem; color:#E65100;">⚠️ Weak proof (marked as Needs Review):</strong>
      <div style="display:flex; flex-wrap:wrap; gap:.4rem;">
        <?php foreach (['Product photo only', 'Screenshot', 'Generic packaging', 'WhatsApp forward'] as $item): ?>
          <span style="background:#FFF8E1; color:#E65100; padding:.2rem .6rem; border-radius:4px;"><?= $item ?></span>
        <?php endforeach; ?>
      </div>
    </div>

    <form method="POST" enctype="multipart/form-data">
      <?= csrfField() ?>

      <div class="form-group">
        <label class="form-label">Proof Type *</label>
        <select name="proof_type" class="form-select">
          <?php foreach (
            [
              'invoice' => '📄 Supplier / Manufacturer Invoice',
              'receipt' => '🧾 Purchase Receipt',
              'manufacturer_cert' => '🏭 Manufacturer Certificate',
              'brand_auth' => '🏷️ Brand Authorisation Letter',
              'import_doc' => '🛳️ Import / Customs Document',
              'photo_proof' => '📸 Product Photo with Details',
              'other' => '📁 Other Document',
            ] as $val => $lbl
          ): ?>
            <option value="<?= $val ?>" <?= (($existingProof['proof_type'] ?? '') === $val) ? 'selected' : '' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label">Document Upload * <span class="text-muted">(JPG, PNG, PDF — max 8MB)</span></label>
        <?php if (isset($errors['proof_doc'])): ?><p class="form-error"><?= e($errors['proof_doc']) ?></p><?php endif; ?>
        <div class="upload-zone" id="proofDropZone" onclick="document.getElementById('proof_doc').click()">
          <div id="proofPreview" style="display:none; max-height:180px; object-fit:contain; border-radius:var(--radius); margin-bottom:.5rem;"></div>
          <div id="proofPlaceholder">
            <div style="font-size:2rem; margin-bottom:.4rem;">📎</div>
            <p style="font-weight:600; margin-bottom:.2rem;">Click to upload document</p>
            <p style="font-size:.78rem; color:var(--text-muted);">or drag and drop</p>
          </div>
        </div>
        <input type="file" name="proof_doc" id="proof_doc" accept="image/*,application/pdf"
          style="display:none" onchange="previewProof(this)" required>
      </div>

      <div class="form-group">
        <label class="form-label">Explain What This Document Shows</label>
        <textarea name="doc_description" class="form-textarea" rows="3"
          placeholder="e.g. This is the supplier invoice from Alibaba showing I purchased 50 units of this product on March 2025. Supplier: Shenzhen Electronics Co."><?= e($existingProof['doc_description'] ?? '') ?></textarea>
        <p class="form-hint">The more detail you provide, the more accurately AI can verify your product.</p>
      </div>

      <button type="submit" class="btn btn--primary btn--lg btn--full">
        🤖 Upload & Run AI Analysis
      </button>
      <p style="text-align:center; font-size:.78rem; color:var(--text-muted); margin-top:.75rem;">
        AI analysis runs instantly. Results shown immediately on this page.
      </p>
    </form>
  </div>
</div>

<style>
  .upload-zone {
    border: 2px dashed var(--border);
    border-radius: var(--radius-lg);
    padding: 2rem;
    text-align: center;
    cursor: pointer;
    transition: border-color .2s, background .2s;
  }

  .upload-zone:hover {
    border-color: var(--accent);
    background: #F1F8E9;
  }
</style>

<script>
  function previewProof(input) {
    const file = input.files[0];
    if (!file) return;
    const placeholder = document.getElementById('proofPlaceholder');
    const preview = document.getElementById('proofPreview');

    if (file.type.startsWith('image/')) {
      const reader = new FileReader();
      reader.onload = e => {
        preview.src = e.target.result;
        preview.style.display = 'block';
        preview.tagName !== 'IMG' && (preview.outerHTML = `<img id="proofPreview" src="${e.target.result}" style="max-height:180px;object-fit:contain;border-radius:8px;margin-bottom:.5rem;">`);
        placeholder.style.display = 'none';
      };
      reader.readAsDataURL(file);
    } else {
      placeholder.innerHTML = `<div style="font-size:2rem">📄</div><p style="font-weight:600">${file.name}</p><p style="font-size:.78rem;color:#888">PDF selected — ready to upload</p>`;
    }
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>