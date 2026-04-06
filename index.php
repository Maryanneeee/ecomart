<?php
// index.php — EcoMart Homepage
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Home';
$db = getDB();

// Fetch featured products (active, ordered by views + eco score)
$featuredProducts = $db->query("
    SELECT p.*, c.name AS category_name,
           (SELECT AVG(rating) FROM reviews r WHERE r.product_id = p.id AND r.is_hidden = 0) AS avg_rating,
           (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id AND r.is_hidden = 0) AS review_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.status = 'active'
    ORDER BY (p.view_count * 0.4 + p.eco_score * 0.6) DESC
    LIMIT 8
")->fetchAll();

// Fetch eco-certified products
$ecoProducts = $db->query("
    SELECT p.*, c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.status = 'active' AND p.eco_score >= 70
    ORDER BY p.eco_score DESC
    LIMIT 4
")->fetchAll();

// Count stats for hero
$totalProducts = $db->query("SELECT COUNT(*) FROM products WHERE status='active'")->fetchColumn();
$totalSellers  = $db->query("SELECT COUNT(*) FROM users WHERE role='seller'")->fetchColumn();
$ecoCount      = $db->query("SELECT COUNT(*) FROM products WHERE status='active' AND eco_score >= 60")->fetchColumn();

require_once __DIR__ . '/includes/header.php';
?>

<!-- ── HERO ── -->
<section class="hero">
  <div class="container">
    <div class="hero__inner">
      <div class="hero__content">
        <span class="hero__tag">🌍 Africa's AI Marketplace</span>
        <h1 class="hero__title">
          Shop Smart,<br>
          Live <span>Greener</span>
        </h1>
        <p class="hero__sub">
          AI-powered recommendations tailored to you. Authentic products, verified by blockchain.
          Pay with M-Pesa, shop local.
        </p>

        <div class="hero__cta">
          <a href="<?= url('pages/search.php') ?>" class="btn btn--primary btn--lg">🛒 Start Shopping</a>
          <a href="<?= url('pages/eco-filter.php') ?>" class="btn btn--outline btn--lg">🌿 Eco Products</a>
        </div>
        <div style="margin-top: 2.5rem; max-width: 600px;">

          <div style="background: rgba(255, 255, 255, 0.1); backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.2); border-radius: 50px; padding: 8px; display: flex; align-items: center; box-shadow: 0 4px 15px rgba(0,0,0,0.1);">
            <span style="padding: 0 15px; font-size: 1.2rem;">✨</span>
            <style>
              /* Make the placeholder text bright and visible */
              #hero-ai-text::placeholder {
                color: rgba(255, 255, 255, 0.85) !important;
                font-weight: 500;
                opacity: 1;
                /* Firefox lowers opacity by default */
              }
            </style>
            <input type="text" id="hero-ai-text" placeholder="I'm feeling... (e.g., stressed, energetic, ready for a party)" style="background: transparent; border: none; color: white; flex: 1; outline: none; font-size: 1rem;">
            <button onclick="window.triggerAIChat(document.getElementById('hero-ai-text').value)" style="background: #2E8B57; color: white; border: none; padding: 12px 24px; border-radius: 30px; cursor: pointer; font-weight: 600; transition: background 0.2s;">
              Ask AI
            </button>
          </div>

          <div style="margin-top: 1rem; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <span style="color: rgba(255,255,255,0.7); font-size: 0.85rem;">Set a mood:</span>

            <button onclick="window.triggerAIChat('I am feeling very relaxed and want comfortable, cozy items.')" style="background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 14px; border-radius: 20px; cursor: pointer; font-size: 0.85rem;">
              😌 Relaxed
            </button>

            <button onclick="window.triggerAIChat('I feel adventurous and want outdoor or travel items.')" style="background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 14px; border-radius: 20px; cursor: pointer; font-size: 0.85rem;">
              🧗 Adventurous
            </button>

            <button onclick="window.triggerAIChat('I am feeling productive and need workspace upgrades.')" style="background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 14px; border-radius: 20px; cursor: pointer; font-size: 0.85rem;">
              💻 Productive
            </button>
          </div>
        </div>
        <div class="hero__stats">
          <div class="hero__stat">
            <strong><?= number_format((int)$totalProducts) ?>+</strong>
            <span>Products</span>
          </div>
          <div class="hero__stat">
            <strong><?= number_format((int)$totalSellers) ?>+</strong>
            <span>Local Sellers</span>
          </div>
          <div class="hero__stat">
            <strong><?= number_format((int)$ecoCount) ?>+</strong>
            <span>Eco Products</span>
          </div>
        </div>
      </div>
      <div class="hero__visual">🛍️</div>
    </div>
  </div>
</section>

<!-- ── FEATURES BAR ── -->
<section style="background:#fff; border-bottom: 1px solid var(--border); padding: 1rem 0;">
  <div class="container">
    <div style="display:grid; grid-template-columns: repeat(4,1fr); gap:1rem; text-align:center;">
      <div>📱 <strong>M-Pesa</strong> <span style="color:var(--text-muted); font-size:.8rem; display:block;">Instant mobile payments</span></div>
      <div>🔒 <strong>Verified</strong> <span style="color:var(--text-muted); font-size:.8rem; display:block;">Blockchain authenticity</span></div>
      <div>🚀 <strong>Fast Delivery</strong> <span style="color:var(--text-muted); font-size:.8rem; display:block;">Same-day in Nairobi</span></div>
      <div>🌿 <strong>Eco Certified</strong> <span style="color:var(--text-muted); font-size:.8rem; display:block;">Sustainable sourcing</span></div>
    </div>
  </div>
</section>

<!-- ── AI PERSONALIZED RECOMMENDATIONS ── -->
<section style="padding: 3rem 0;">
  <div class="container">
    <div class="section-header">
      <h2 class="section-title">🔥 Featured Products</h2>
      <a href="<?= url('pages/search.php') ?>" class="section-link">View all →</a>
    </div>

    <div class="products-grid">
      <?php if (empty($featuredProducts)): ?>
        <div style="grid-column:1/-1; text-align:center; padding:3rem; color:var(--text-muted);">
          <p style="font-size:2rem">🛒</p>
          <p>No products yet. <a href="<?= url('pages/register.php?seller=1') ?>">Become a seller</a> to list your first product!</p>
        </div>
      <?php else: ?>
        <?php foreach ($featuredProducts as $product):
          $eco   = ecoScoreLabel($product['eco_score'] ?? 0);
          $image = getProductImage($product);
        ?>
          <div class="product-card-wrap">
            <div class="card product-card" data-eco-score="<?= (int)$product['eco_score'] ?>">

              <div class="product-card__img">
                <a href="<?= url('pages/product.php?id=' . $product['id']) ?>">
                  <img src="<?= e($image) ?>" alt="<?= e($product['name']) ?>" loading="lazy">
                </a>

                <!-- Badges -->
                <div class="product-card__badges">
                  <?php if ($product['eco_score'] >= 60): ?>
                    <span class="badge-eco">🌿 Eco <?= (int)$product['eco_score'] ?></span>
                  <?php endif; ?>
                  <?php if ($product['is_local']): ?>
                    <span class="badge-local">📍 Local</span>
                  <?php endif; ?>
                  <?php if ($product['original_price'] && $product['original_price'] > $product['price']): ?>
                    <?php $disc = round((1 - $product['price'] / $product['original_price']) * 100); ?>
                    <span class="badge-sale">-<?= $disc ?>%</span>
                  <?php endif; ?>
                </div>

                <!-- Wishlist Button -->
                <button
                  class="product-card__wishlist"
                  onclick="toggleWishlist(<?= $product['id'] ?>, this)"
                  title="Add to wishlist"
                  aria-label="Toggle wishlist">
                  🤍
                </button>
              </div>

              <div class="product-card__body">
                <p class="product-card__name">
                  <a href="<?= url('pages/product.php?id=' . $product['id']) ?>">
                    <?= e($product['name']) ?>
                  </a>
                </p>
                <div class="product-card__price">
                  <span class="price-current"><?= formatPrice((float)$product['price'], $product['currency']) ?></span>
                  <?php if ($product['original_price'] && $product['original_price'] > $product['price']): ?>
                    <span class="price-original"><?= formatPrice((float)$product['original_price'], $product['currency']) ?></span>
                  <?php endif; ?>
                </div>
                <?php if ($product['eco_score'] > 0): ?>
                  <div class="eco-bar">
                    <span>🌿</span>
                    <div class="eco-bar__track">
                      <div class="eco-bar__fill" style="width:<?= (int)$product['eco_score'] ?>%; background:<?= $eco['color'] ?>;"></div>
                    </div>
                    <span style="color:<?= $eco['color'] ?>; font-weight:600;"><?= $eco['label'] ?></span>
                  </div>
                <?php endif; ?>
              </div>

              <div class="product-card__footer">
                <button
                  class="btn btn--primary btn--full btn--sm"
                  data-cart-id="<?= $product['id'] ?>"
                  onclick="addToCart(<?= $product['id'] ?>)">
                  🛒 Add to Cart
                </button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- ── ECO SPOTLIGHT ── -->
<?php if (!empty($ecoProducts)): ?>
  <section style="padding: 2rem 0 3rem; background:#F1F8E9;">
    <div class="container">
      <div class="section-header">
        <h2 class="section-title">🌿 Eco Spotlight</h2>
        <a href="<?= url('pages/eco-filter.php') ?>" class="section-link">See all eco products →</a>
      </div>
      <div class="products-grid">
        <?php foreach ($ecoProducts as $product):
          $eco   = ecoScoreLabel($product['eco_score'] ?? 0);
          $image = getProductImage($product);
        ?>
          <div class="card product-card" data-eco-score="<?= (int)$product['eco_score'] ?>">
            <div class="product-card__img">
              <a href="<?= url('pages/product.php?id=' . $product['id']) ?>">
                <img src="<?= e($image) ?>" alt="<?= e($product['name']) ?>" loading="lazy">
              </a>
              <div class="product-card__badges">
                <span class="badge-eco">🌿 Eco <?= (int)$product['eco_score'] ?></span>
              </div>
            </div>
            <div class="product-card__body">
              <p class="product-card__name"><a href="<?= url('pages/product.php?id=' . $product['id']) ?>"><?= e($product['name']) ?></a></p>
              <div class="product-card__price">
                <span class="price-current"><?= formatPrice((float)$product['price'], $product['currency']) ?></span>
              </div>
            </div>
            <div class="product-card__footer">
              <button class="btn btn--primary btn--full btn--sm" data-cart-id="<?= $product['id'] ?>" onclick="addToCart(<?= $product['id'] ?>)">🛒 Add to Cart</button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<!-- ── GROUP BUYS CTA ── -->
<section style="padding: 3rem 0;">
  <div class="container">
    <div class="card" style="background: linear-gradient(135deg, var(--primary), var(--primary-light)); color:#fff; padding:2.5rem; display:flex; align-items:center; justify-content:space-between; gap:2rem; flex-wrap:wrap;">
      <div>
        <h2 style="font-size:1.5rem; font-weight:800; margin-bottom:.5rem;">👥 Group Deals — Save More Together</h2>
        <p style="color:rgba(255,255,255,.8);">Join group buys with your community and unlock up to 40% discounts when enough people join.</p>
      </div>
      <a href="<?= url('pages/group-buys.php') ?>" class="btn btn--primary btn--lg" style="background:white; color:var(--primary); white-space:nowrap;">View Active Deals</a>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>