<?php

/**
 * includes/product-card.php
 * Reusable product card. Expects $p array with product fields.
 * Usage: foreach ($products as $p): include 'product-card.php'; endforeach;
 */

$images     = json_decode($p['images_json'] ?? '[]', true);
$firstImage = !empty($images) ? url('assets/images/uploads/' . $images[0]) : null;
$imgSrc = $firstImage ?: null;
$placeholder = null; // unused — placeholder handled in HTML

$ecoScore   = (int)($p['eco_score'] ?? 0);
$ecoColor   = match (true) {
  $ecoScore >= 90 => '#1B5E20',
  $ecoScore >= 75 => '#2E7D32',
  $ecoScore >= 60 => '#388E3C',
  $ecoScore >= 40 => '#F9A825',
  default         => '#C62828',
};

$hasDiscount   = !empty($p['original_price']) && $p['original_price'] > $p['price'];
$discountPct   = $hasDiscount ? round((1 - $p['price'] / $p['original_price']) * 100) : 0;
$isLocal       = !empty($p['is_local']);
$isEthical     = !empty($p['ethical_sourcing']);
$isVerified    = !empty($p['is_verified_seller']);
$productUrl    = url('pages/product.php?slug=' . urlencode($p['slug'] ?? ''));
$sellerName    = e($p['seller_name'] ?? 'EcoMart Seller');
?>

<div class="product-card" data-product-id="<?= (int)$p['id'] ?>">

  <!-- Image -->
  <a href="<?= $productUrl ?>" class="product-card__img-wrap">
    <?php if ($imgSrc): ?>
      <img src="<?= e($imgSrc) ?>"
        alt="<?= e($p['name'] ?? '') ?>"
        class="product-card__img"
        loading="lazy"
        onerror="this.parentNode.innerHTML+='<div class=\'no-img-placeholder\'><?= e(mb_strtoupper(mb_substr($p['name'] ?? '?', 0, 2))) ?></div>';this.remove()">
    <?php else: ?>
      <div class="no-img-placeholder"><?= e(mb_strtoupper(mb_substr($p['name'] ?? '?', 0, 2))) ?></div>
    <?php endif; ?>

    <!-- Badges -->
    <div class="product-card__badges">
      <?php if ($hasDiscount): ?>
        <span class="product-badge product-badge--sale">-<?= $discountPct ?>%</span>
      <?php endif; ?>
      <?php if ($isLocal): ?>
        <span class="product-badge product-badge--local">🇰🇪</span>
      <?php endif; ?>
    </div>

    <!-- Wishlist button -->
    <button class="product-card__wishlist"
      onclick="toggleWishlist(event, <?= (int)$p['id'] ?>)"
      aria-label="Add to wishlist">
      ❤️
    </button>
  </a>

  <!-- Info -->
  <div class="product-card__body">

    <!-- Seller -->
    <p class="product-card__seller">
      <?= $sellerName ?>
      <?php if ($isVerified): ?>
        <span title="Verified Seller" style="color:#00A651;">✓</span>
      <?php endif; ?>
    </p>

    <!-- Name -->
    <a href="<?= $productUrl ?>" class="product-card__name">
      <?= e($p['name'] ?? '') ?>
    </a>

    <!-- Eco score + badges -->
    <div class="product-card__meta">
      <span class="eco-badge" style="background:<?= $ecoColor ?>1a; color:<?= $ecoColor ?>; border:1px solid <?= $ecoColor ?>40;">
        🌿 <?= $ecoScore ?>
      </span>
      <?php if ($isEthical): ?>
        <span class="eco-badge" style="background:#E3F2FD; color:#1565C0; border:1px solid #90CAF9;">
          ✅ Ethical
        </span>
      <?php endif; ?>
    </div>

    <!-- Price row -->
    <div class="product-card__price-row">
      <div>
        <span class="product-card__price">
          KSh <?= number_format((float)$p['price'], 0) ?>
        </span>
        <?php if ($hasDiscount): ?>
          <span class="product-card__original">
            KSh <?= number_format((float)$p['original_price'], 0) ?>
          </span>
        <?php endif; ?>
      </div>

      <!-- Add to cart -->
      <?php
      $__pid = (int)($p['id'] ?? $p['product_id'] ?? 0);
      // Check if the user is a seller or admin
      $__isSellerOrAdmin = isset($_SESSION['user_role']) && in_array($_SESSION['user_role'], ['seller', 'admin']);
      ?>

      <?php if (!$__isSellerOrAdmin): ?>
        <button class="product-card__cart-btn"
          onclick="addToCart(<?= $__pid ?>)"
          data-cart-id="<?= $__pid ?>"
          <?= (($p['stock_qty'] ?? 0) < 1) ? 'disabled' : '' ?>>
          <?= (($p['stock_qty'] ?? 0) < 1) ? 'Out of stock' : '🛒' ?>
        </button>
      <?php endif; ?>
    </div>

  </div>
</div>

<?php if (!defined('PRODUCT_CARD_STYLES_LOADED')): define('PRODUCT_CARD_STYLES_LOADED', true); ?>
  <style>
    .products-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
      gap: 1.25rem;
    }

    .product-card {
      background: #fff;
      border: 1px solid var(--border, #e5e7eb);
      border-radius: var(--radius, 8px);
      overflow: hidden;
      transition: box-shadow .2s, transform .2s;
      display: flex;
      flex-direction: column;
    }

    .product-card:hover {
      box-shadow: 0 4px 20px rgba(0, 0, 0, .1);
      transform: translateY(-2px);
    }

    .product-card__img-wrap {
      position: relative;
      display: block;
      aspect-ratio: 1;
      overflow: hidden;
      background: #f5f5f5;
    }

    .no-img-placeholder {
      width: 100%;
      height: 100%;
      background: linear-gradient(135deg, #e8f5e9, #c8e6c9);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 2.5rem;
      font-weight: 800;
      color: #2e7d32;
      letter-spacing: -.05em;
    }

    .product-card__img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: transform .3s;
    }

    .product-card:hover .product-card__img {
      transform: scale(1.04);
    }

    .product-card__badges {
      position: absolute;
      top: 8px;
      left: 8px;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }

    .product-badge {
      padding: .18rem .5rem;
      border-radius: 99px;
      font-size: .7rem;
      font-weight: 700;
    }

    .product-badge--sale {
      background: #E53935;
      color: #fff;
    }

    .product-badge--local {
      background: #fff;
    }

    .product-card__wishlist {
      position: absolute;
      top: 8px;
      right: 8px;
      background: rgba(255, 255, 255, .9);
      border: none;
      border-radius: 50%;
      width: 32px;
      height: 32px;
      font-size: .9rem;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      opacity: 0;
      transition: opacity .2s;
    }

    .product-card:hover .product-card__wishlist {
      opacity: 1;
    }

    .product-card__body {
      padding: .85rem;
      display: flex;
      flex-direction: column;
      gap: .35rem;
      flex: 1;
    }

    .product-card__seller {
      font-size: .72rem;
      color: var(--text-muted, #6b7280);
      margin: 0;
    }

    .product-card__name {
      font-size: .88rem;
      font-weight: 600;
      color: var(--text, #111);
      text-decoration: none;
      line-height: 1.35;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .product-card__name:hover {
      color: var(--primary, #00A651);
    }

    .product-card__meta {
      display: flex;
      flex-wrap: wrap;
      gap: .3rem;
    }

    .eco-badge {
      padding: .15rem .45rem;
      border-radius: 99px;
      font-size: .68rem;
      font-weight: 600;
    }

    .product-card__price-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-top: auto;
      padding-top: .35rem;
    }

    .product-card__price {
      font-size: .95rem;
      font-weight: 700;
      color: var(--primary, #00A651);
    }

    .product-card__original {
      font-size: .75rem;
      color: var(--text-muted, #6b7280);
      text-decoration: line-through;
      margin-left: .35rem;
    }

    .product-card__cart-btn {
      background: var(--primary, #00A651);
      color: #fff;
      border: none;
      border-radius: var(--radius, 8px);
      width: 34px;
      height: 34px;
      font-size: .95rem;
      cursor: pointer;
      transition: background .2s;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .product-card__cart-btn:hover {
      background: #007a3d;
    }

    .product-card__cart-btn:disabled {
      background: #ccc;
      cursor: not-allowed;
      font-size: .65rem;
      width: auto;
      padding: 0 .5rem;
    }

    @media (max-width: 640px) {
      .products-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: .75rem;
      }
    }
  </style>
<?php endif; ?>

<script>
  // addToCart and toggleWishlist are defined in main.js
  // Fallback showToast in case page doesn't load main.js
  if (typeof showToast === 'undefined') {
    function showToast(msg, type = 'success') {
      const t = document.createElement('div');
      t.style.cssText = `position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;padding:.75rem 1.25rem;
      border-radius:8px;font-size:.88rem;font-weight:500;color:#fff;
      background:${type==='success'?'#2E7D32':'#C62828'};box-shadow:0 4px 12px rgba(0,0,0,.15);`;
      t.textContent = msg;
      document.body.appendChild(t);
      setTimeout(() => t.remove(), 3000);
    }
  }
</script>