<?php
// pages/product.php — Product detail page
error_reporting(0);
require_once __DIR__ . '/../includes/bootstrap.php';

$db   = getDB();
$slug = trim($_GET['slug'] ?? '');
$id   = (int)($_GET['id'] ?? 0);

if ($slug) {
  $stmt = $db->prepare("
        SELECT p.*, u.name AS seller_name, u.is_verified_seller, u.region AS seller_region,
               c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon
        FROM products p
        JOIN users u ON p.seller_id = u.id
        JOIN categories c ON p.category_id = c.id
        WHERE p.slug = ? AND p.status = 'active'
    ");
  $stmt->execute([$slug]);
} else {
  $stmt = $db->prepare("
        SELECT p.*, u.name AS seller_name, u.is_verified_seller, u.region AS seller_region,
               c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon
        FROM products p
        JOIN users u ON p.seller_id = u.id
        JOIN categories c ON p.category_id = c.id
        WHERE p.id = ? AND p.status = 'active'
    ");
  $stmt->execute([$id]);
}
$product = $stmt->fetch();

if (!$product) {
  header('Location: ' . url('pages/search.php'));
  exit;
}

// Track view
try {
  $db->prepare("UPDATE products SET view_count = view_count + 1 WHERE id = ?")->execute([$product['id']]);
} catch (Exception $e) {
}

$images = json_decode($product['images_json'] ?? '[]', true) ?: [];
$images = array_map(fn($img) => url('assets/images/uploads/' . $img), $images);

$related = $db->prepare("
    SELECT p.*, u.name AS seller_name, u.is_verified_seller, u.region AS seller_region
    FROM products p JOIN users u ON p.seller_id = u.id
    WHERE p.category_id = ? AND p.id != ? AND p.status = 'active' ORDER BY p.eco_score DESC LIMIT 4
");
$related->execute([$product['category_id'], $product['id']]);
$relatedProducts = $related->fetchAll();

$revStmt = $db->prepare("SELECT r.rating, r.comment, r.created_at, u.name AS user_name FROM reviews r JOIN users u ON r.user_id = u.id WHERE r.product_id = ? AND r.is_hidden = 0 ORDER BY r.created_at DESC");
$revStmt->execute([$product['id']]);
$productReviews = $revStmt->fetchAll();

$ecoScore = (int)$product['eco_score'];
$ecoColor = match (true) {
  $ecoScore >= 90 => '#1B5E20',
  $ecoScore >= 75 => '#2E7D32',
  $ecoScore >= 60 => '#388E3C',
  $ecoScore >= 40 => '#F9A825',
  default => '#C62828'
};

$hasDiscount = !empty($product['original_price']) && $product['original_price'] > $product['price'];
$discountPct = $hasDiscount ? round((1 - $product['price'] / $product['original_price']) * 100) : 0;

$pageTitle = $product['name'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="padding-top:1.5rem; padding-bottom:4rem; max-width:1100px;">

  <nav style="font-size:.82rem; color:var(--text-muted); margin-bottom:1.5rem;">
    <a href="<?= url() ?>" style="color:var(--text-muted); text-decoration:none;">Home</a> <span style="margin:0 .4rem;">›</span>
    <a href="<?= url('pages/category.php?slug=' . $product['category_slug']) ?>" style="color:var(--text-muted); text-decoration:none;">
      <?= e($product['category_icon'] ?? '') ?> <?= e($product['category_name']) ?>
    </a> <span style="margin:0 .4rem;">›</span>
    <span><?= e($product['name']) ?></span>
  </nav>

  <div style="display:grid; grid-template-columns:1fr 1fr; gap:2.5rem; align-items:start;">
    <div>
      <div id="mainImgWrap" style="aspect-ratio:1; border-radius:var(--radius-lg); overflow:hidden; background:#f5f5f5; border:1px solid var(--border); margin-bottom:.75rem;">
        <?php if (!empty($images)): ?>
          <img id="mainImg" src="<?= e($images[0]) ?>" alt="<?= e($product['name']) ?>" style="width:100%; height:100%; object-fit:cover;">
        <?php endif; ?>
      </div>
      <?php if (count($images) > 1): ?>
        <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
          <?php foreach ($images as $i => $img): ?>
            <img src="<?= e($img) ?>" onclick="document.getElementById('mainImg').src='<?= e($img) ?>'" style="width:64px; height:64px; object-fit:cover; border-radius:var(--radius); border:2px solid <?= $i === 0 ? 'var(--primary)' : 'var(--border)' ?>; cursor:pointer;">
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div>
      <h1 style="font-size:1.5rem; font-weight:700; margin:0 0 .75rem; line-height:1.3;"><?= e($product['name']) ?></h1>
      <p style="font-size:.85rem; color:var(--text-muted); margin-bottom:1rem;">
        <?= ('Sold by') ?> <strong style="color:var(--text);"><?= e($product['seller_name']) ?></strong>
        <?php if (!empty($product['is_verified_seller'])): ?> <span style="color:#00A651; font-size:.8rem;">✓ <?= ('Verified') ?></span> <?php endif; ?>
      </p>

      <div style="display:flex; align-items:baseline; gap:.75rem; margin-bottom:1.25rem;">
        <span style="font-size:1.9rem; font-weight:800; color:var(--primary);">KSh <?= number_format((float)$product['price'], 0) ?></span>
        <?php if ($hasDiscount): ?>
          <span style="font-size:1rem; color:var(--text-muted); text-decoration:line-through;">KSh <?= number_format((float)$product['original_price'], 0) ?></span>
          <span style="background:#E53935; color:#fff; padding:.2rem .65rem; border-radius:99px; font-size:.82rem; font-weight:700;">-<?= $discountPct ?>% <?= ('Sale') ?></span>
        <?php endif; ?>
      </div>

      <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:.75rem; margin-bottom:.5rem;">
        <div style="background:#f9fafb; border:1px solid var(--border); border-radius:var(--radius); padding:.75rem; text-align:center;">
          <div style="font-size:1.3rem; font-weight:800; color:<?= $ecoColor ?>;"><?= $ecoScore ?></div>
          <div style="font-size:.72rem; color:var(--text-muted);"><?= ('Eco Score') ?></div>
        </div>
        <div style="background:#f9fafb; border:1px solid var(--border); border-radius:var(--radius); padding:.75rem; text-align:center;">
          <div style="font-size:1.3rem; font-weight:800; color:#1565C0;"><?= number_format((float)($product['carbon_footprint'] ?? 0), 1) ?></div>
          <div style="font-size:.72rem; color:var(--text-muted);">kg CO₂</div>
        </div>
        <div style="background:#f9fafb; border:1px solid var(--border); border-radius:var(--radius); padding:.75rem; text-align:center;">
          <div style="font-size:1.3rem; font-weight:800; color:#E65100;"><?= (int)($product['stock_qty'] ?? 0) ?></div>
          <div style="font-size:.72rem; color:var(--text-muted);"><?= ('In Stock') ?></div>
        </div>
      </div>

      <div style="text-align: right; margin-bottom: 1.5rem;">
        <button onclick="document.getElementById('ecoModal').style.display='flex'" style="background:none; border:none; color:var(--primary); font-size:0.85rem; font-weight:600; cursor:pointer; text-decoration:underline;">
          🌱 How we grade products
        </button>
      </div>

      <div style="display:flex; gap:.75rem; align-items:center; margin-bottom:1rem;">
        <div style="display:flex; align-items:center; border:1px solid var(--border); border-radius:var(--radius); overflow:hidden;">
          <button onclick="changeQty(-1)" style="padding:.6rem .9rem; background:var(--bg); border:none; cursor:pointer; font-size:1.1rem; font-weight:600;">−</button>
          <input type="number" id="qty" value="1" min="1" max="<?= (int)$product['stock_qty'] ?>" style="width:50px; text-align:center; border:none; border-left:1px solid var(--border); border-right:1px solid var(--border); padding:.6rem 0; font-size:.95rem;">
          <button onclick="changeQty(1)" style="padding:.6rem .9rem; background:var(--bg); border:none; cursor:pointer; font-size:1.1rem; font-weight:600;">+</button>
        </div>
        <button onclick="addToCart(PRODUCT_ID)" class="btn btn--primary" style="flex:1; padding:.75rem; font-size:1rem;" <?= ($product['stock_qty'] ?? 0) < 1 ? 'disabled' : '' ?>>
          <?= ($product['stock_qty'] ?? 0) < 1 ? '😔 ' . ('Out of Stock') : '🛒 ' . ('Add to Cart') ?>
        </button>
      </div>

      <div style="margin-bottom:1.5rem;">
        <h3 style="font-size:.95rem; font-weight:700; margin-bottom:.5rem;">About this product</h3>
        <p style="font-size:.88rem; line-height:1.7; color:var(--text); margin:0;"><?= nl2br(e($product['description'] ?? '')) ?></p>
      </div>
    </div>
  </div>

  <div style="margin-top: 3rem; margin-bottom: 2rem;">
    <h3 style="font-size: 1.15rem; font-weight: 700; margin-bottom: 1.25rem; color: #1e293b;"><?= ('reviews') ?> (<?= count($productReviews) ?>)</h3>
    <?php if (empty($productReviews)): ?>
      <p style="color: #64748b; font-size: 0.95rem; background: #f8fafc; padding: 20px; border-radius: 8px; border: 1px dashed #cbd5e1; text-align: center;">No reviews yet.</p>
    <?php else: ?>
      <div style="display: flex; flex-direction: column; gap: 1rem;">
        <?php foreach ($productReviews as $rev): ?>
          <div style="background: white; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
              <strong style="color: #1e293b; font-size: 0.95rem;"><?= e($rev['user_name']) ?></strong>
              <div style="color: #f59e0b; font-size: 0.9rem;"><?= str_repeat('⭐', $rev['rating']) ?></div>
            </div>
            <p style="margin: 0 0 10px 0; font-size: 0.95rem; color: #334155; line-height: 1.6;"><?= nl2br(e($rev['comment'])) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div style="background: #f8fafc; padding: 20px; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 3rem;">
    <h3 style="margin-bottom: 15px; color: #1e293b; display: flex; align-items: center; gap: 8px; font-size: 1.15rem; font-weight: 700;">
      Leave a Review <span style="font-size: 0.75rem; background: #e0f2fe; color: #0369a1; padding: 3px 8px; border-radius: 12px; font-weight: bold;">🛡️ AI Verified</span>
    </h3>

    <input type="hidden" id="review-product-id" value="<?= (int)$product['id'] ?>">

    <select id="review-rating" style="width: 100%; max-width: 250px; padding: 10px; margin-bottom: 12px; border-radius: 6px; border: 1px solid #cbd5e1; display: block;">
      <option value="5">⭐⭐⭐⭐⭐ (5/5)</option>
      <option value="4">⭐⭐⭐⭐ (4/5)</option>
      <option value="3">⭐⭐⭐ (3/5)</option>
      <option value="2">⭐⭐ (2/5)</option>
      <option value="1">⭐ (1/5)</option>
    </select>

    <textarea id="review-comment" rows="4" placeholder="What did you think of this product? Was it high quality? Eco-friendly?" style="width: 100%; padding: 12px; margin-bottom: 12px; border-radius: 6px; border: 1px solid #cbd5e1; resize: vertical; font-family: inherit;"></textarea>

    <button id="submit-review-btn" style="background: #2E8B57; color: white; border: none; padding: 10px 24px; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background 0.2s;">
      Submit Review
    </button>

    <p id="review-status" style="margin-top: 12px; font-size: 0.95rem; font-weight: bold;"></p>
  </div>
</div>

<script>
  const PRODUCT_ID = <?= (int)$product['id'] ?>;
  const MAX_QTY = <?= (int)($product['stock_qty'] ?? 0) ?>;

  function changeQty(delta) {
    const input = document.getElementById('qty');
    input.value = Math.max(1, Math.min(MAX_QTY, parseInt(input.value) + delta));
  }

  // RESTORED: Submit Review Script
  document.getElementById('submit-review-btn')?.addEventListener('click', async function() {
    const btn = this;
    const statusText = document.getElementById('review-status');
    const productId = document.getElementById('review-product-id').value;
    const rating = document.getElementById('review-rating').value;
    const comment = document.getElementById('review-comment').value.trim();

    if (!comment) {
      statusText.style.color = '#dc2626';
      statusText.innerText = 'Please write a comment first.';
      return;
    }

    btn.innerText = 'Analyzing with AI...';
    btn.disabled = true;
    btn.style.opacity = '0.7';

    try {
      const formData = new URLSearchParams();
      formData.append('product_id', productId);
      formData.append('rating', rating);
      formData.append('comment', comment);

      // Add fallback URL if APP_URL isn't defined perfectly
      const baseUrl = '<?= rtrim(defined("APP_URL") ? APP_URL : ((isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off" ? "https" : "http") . "://" . $_SERVER["HTTP_HOST"] . "/ecomart"), "/") ?>';

      const response = await fetch(baseUrl + '/api/submit-review.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: formData.toString()
      });

      const data = await response.json();

      if (data.success) {
        statusText.style.color = data.debug_ai_verdict === 'Fake' ? '#ea580c' : '#16a34a';
        statusText.innerText = `✔️ ${data.message} (AI Verdict: ${data.debug_ai_reason})`;
        document.getElementById('review-comment').value = '';

        if (data.debug_ai_verdict !== 'Fake') {
          setTimeout(() => location.reload(), 2000);
        }
      } else {
        statusText.style.color = '#dc2626';
        statusText.innerText = '❌ ' + data.message;
      }
    } catch (error) {
      statusText.style.color = '#dc2626';
      statusText.innerText = 'Connection error.';
    } finally {
      btn.innerText = 'Submit Review';
      btn.disabled = false;
      btn.style.opacity = '1';
    }
  });
</script>

<div id="ecoModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center; backdrop-filter: blur(4px);">
  <div style="background: #fff; width: 90%; max-width: 500px; border-radius: 12px; padding: 2rem; box-shadow: 0 10px 25px rgba(0,0,0,0.2); position: relative; max-height: 90vh; overflow-y: auto;">

    <button onclick="document.getElementById('ecoModal').style.display='none'" style="position: absolute; top: 15px; right: 15px; background: #f1f5f9; border: none; width: 30px; height: 30px; border-radius: 50%; cursor: pointer; font-weight: bold; color: #64748b; transition: background 0.2s;" onmouseover="this.style.background='#e2e8f0'" onmouseout="this.style.background='#f1f5f9'">✕</button>

    <h2 style="margin-top: 0; margin-bottom: 1.5rem; font-size: 1.4rem; color: #1e293b; display: flex; align-items: center; gap: 10px;">
      🌱 Our Sustainability Promise
    </h2>

    <div style="margin-bottom: 1.5rem;">
      <h3 style="font-size: 1.05rem; color: #0f172a; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 8px;">
        <span style="background: #e8f5e9; color: #2e7d32; padding: 4px 8px; border-radius: 6px; font-size: 0.8rem;">Eco Score</span>
      </h3>
      <p style="font-size: 0.9rem; color: #475569; line-height: 1.6; margin: 0;">
        Our Eco Score (0-100) helps you shop your values. We calculate this score based on how the product is made, what materials are used, and how far it travels. A score of 90+ means the product is highly sustainable, locally sourced, and ethically produced!
      </p>
    </div>

    <div style="margin-bottom: 1.5rem;">
      <h3 style="font-size: 1.05rem; color: #0f172a; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 8px;">
        <span style="background: #e0f2fe; color: #0369a1; padding: 4px 8px; border-radius: 6px; font-size: 0.8rem;">Carbon Footprint</span>
      </h3>
      <p style="font-size: 0.9rem; color: #475569; line-height: 1.6; margin: 0;">
        Every product requires energy to make and ship. The Carbon Footprint (measured in kg CO₂) shows the estimated emissions for this exact item. For context, driving a normal car for one mile produces about 0.4 kg of CO₂. Lower numbers mean a happier earth!
      </p>
    </div>

    <div style="margin-bottom: 0.5rem;">
      <h3 style="font-size: 1.05rem; color: #0f172a; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 8px;">
        <span style="background: #fef3c7; color: #b45309; padding: 4px 8px; border-radius: 6px; font-size: 0.8rem;">🛡️ AI Verified Reviews</span>
      </h3>
      <p style="font-size: 0.9rem; color: #475569; line-height: 1.6; margin: 0;">
        We believe in 100% authentic community feedback. Every review submitted to EcoMart is instantly analyzed by our AI Trust & Safety system to filter out spam, bots, and irrelevant content. If you see it on our site, it’s a real review from a real human.
      </p>
    </div>
  </div>
</div>

<script>
  window.addEventListener('click', function(event) {
    const modal = document.getElementById('ecoModal');
    if (event.target === modal) {
      modal.style.display = 'none';
    }
  });
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>