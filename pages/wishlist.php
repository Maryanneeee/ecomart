<?php
// pages/wishlist.php — Wishlist Page
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$db     = getDB();
$userId = $_SESSION['user_id'];

// ── Handle POST actions ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action    = $_POST['action']     ?? '';
    $productId = (int)($_POST['product_id'] ?? 0);

    switch ($action) {
        case 'remove':
            $db->prepare("DELETE FROM wishlists WHERE user_id=? AND product_id=?")
               ->execute([$userId, $productId]);
            flashSuccess('Removed from wishlist.');
            break;

        case 'move_to_cart':
            // Add to cart
            $db->prepare("
                INSERT INTO cart_items (user_id, product_id, quantity)
                VALUES (?, ?, 1)
                ON DUPLICATE KEY UPDATE quantity = quantity + 1
            ")->execute([$userId, $productId]);
            // Remove from wishlist
            $db->prepare("DELETE FROM wishlists WHERE user_id=? AND product_id=?")
               ->execute([$userId, $productId]);
            flashSuccess('Moved to cart! 🛒');
            break;

        case 'move_all_to_cart':
            // Get all wishlist product IDs
            $items = $db->prepare("SELECT product_id FROM wishlists WHERE user_id=?");
            $items->execute([$userId]);
            foreach ($items->fetchAll() as $item) {
                $db->prepare("
                    INSERT INTO cart_items (user_id, product_id, quantity)
                    VALUES (?, ?, 1)
                    ON DUPLICATE KEY UPDATE quantity = quantity + 1
                ")->execute([$userId, $item['product_id']]);
            }
            $db->prepare("DELETE FROM wishlists WHERE user_id=?")->execute([$userId]);
            flashSuccess('All items moved to cart! 🛒');
            break;

        case 'clear':
            $db->prepare("DELETE FROM wishlists WHERE user_id=?")->execute([$userId]);
            flashInfo('Wishlist cleared.');
            break;
    }
    redirect('pages/wishlist.php');
}

// ── Fetch wishlist items ──────────────────────────────────────
$stmt = $db->prepare("
    SELECT w.added_at AS saved_at,
           p.id, p.name, p.price, p.original_price, p.currency,
           p.images_json, p.eco_score, p.stock_qty, p.status,
           p.blockchain_cert, p.proof_status,
           u.name AS seller_name, u.is_verified_seller,
           c.name AS category_name,
           COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id=p.id AND r.is_hidden=0),0) AS avg_rating,
           COALESCE((SELECT COUNT(*) FROM reviews r WHERE r.product_id=p.id AND r.is_hidden=0),0) AS review_count
    FROM wishlists w
    JOIN products p  ON w.product_id = p.id
    JOIN users u     ON p.seller_id  = u.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE w.user_id = ?
    ORDER BY w.added_at DESC
");
$stmt->execute([$userId]);
$items = $stmt->fetchAll();

$pageTitle = 'My Wishlist';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="padding-top:2rem; padding-bottom:4rem;">

  <!-- Header -->
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:2rem; flex-wrap:wrap; gap:1rem;">
    <div>
      <h1 style="font-size:1.5rem; font-weight:800; color:var(--primary);">
        🤍 My Wishlist
        <?php if (!empty($items)): ?>
          <span style="font-size:1rem; font-weight:400; color:var(--text-muted);">(<?= count($items) ?> item<?= count($items) != 1 ? 's' : '' ?>)</span>
        <?php endif; ?>
      </h1>
      <p style="color:var(--text-muted); font-size:.875rem; margin-top:.25rem;">
        Items you've saved for later
      </p>
    </div>

    <?php if (!empty($items)): ?>
      <div style="display:flex; gap:.75rem; flex-wrap:wrap;">
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="move_all_to_cart">
          <button type="submit" class="btn btn--primary">
            🛒 Move All to Cart
          </button>
        </form>
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="clear">
          <button type="submit" class="btn btn--outline-dark"
                  onclick="return confirm('Clear your entire wishlist?')">
            🗑️ Clear All
          </button>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <?php if (empty($items)): ?>
    <!-- Empty state -->
    <div style="text-align:center; padding:5rem 2rem; background:#fff; border-radius:var(--radius-lg); border:1px solid var(--border);">
      <div style="font-size:5rem; margin-bottom:1.25rem;">🤍</div>
      <h2 style="font-size:1.4rem; font-weight:700; color:var(--primary); margin-bottom:.5rem;">Your wishlist is empty</h2>
      <p style="color:var(--text-muted); margin-bottom:2rem; max-width:360px; margin-left:auto; margin-right:auto;">
        Save products you love by clicking the 🤍 heart on any product. They'll appear here for easy access.
      </p>
      <a href="<?= url('pages/search.php') ?>" class="btn btn--primary btn--lg">🛍️ Discover Products</a>
    </div>

  <?php else: ?>
    <!-- Wishlist grid -->
    <div class="wishlist-grid">
      <?php foreach ($items as $item):
        $eco      = ecoScoreLabel((int)$item['eco_score']);
        $image    = getProductImage($item);
        $stars    = round((float)$item['avg_rating']);
        $inStock  = $item['stock_qty'] > 0 && $item['status'] === 'active';
        $discount = $item['original_price'] && $item['original_price'] > $item['price']
                    ? round((1 - $item['price'] / $item['original_price']) * 100) : 0;
        $savedDays = max(0, (int)floor((time() - strtotime($item['saved_at'])) / 86400));
      ?>
        <div class="wishlist-card <?= !$inStock ? 'wishlist-card--outofstock' : '' ?>">

          <!-- Image -->
          <div class="wishlist-card__img">
            <a href="<?= url('pages/product.php?id=' . $item['id']) ?>">
              <img src="<?= e($image) ?>" alt="<?= e($item['name']) ?>" loading="lazy">
            </a>

            <!-- Badges -->
            <div class="wishlist-card__badges">
              <?php if ($discount > 0): ?>
                <span class="badge-sale">-<?= $discount ?>%</span>
              <?php endif; ?>
              <?php if (!$inStock): ?>
                <span style="background:#616161; color:#fff; font-size:.7rem; font-weight:700; padding:.2rem .5rem; border-radius:4px;">Out of Stock</span>
              <?php endif; ?>
            </div>

            <!-- Remove button -->
            <form method="POST" class="wishlist-card__remove-form">
              <?= csrfField() ?>
              <input type="hidden" name="action"     value="remove">
              <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
              <button type="submit" class="wishlist-remove-btn" title="Remove from wishlist">✕</button>
            </form>
          </div>

          <!-- Body -->
          <div class="wishlist-card__body">
            <p style="font-size:.73rem; color:var(--text-muted); margin-bottom:.2rem;"><?= e($item['category_name'] ?? '') ?></p>

            <a href="<?= url('pages/product.php?id=' . $item['id']) ?>" class="wishlist-card__name">
              <?= e($item['name']) ?>
            </a>

            <!-- Trust badges -->
            <div style="display:flex; flex-wrap:wrap; gap:.3rem; margin:.4rem 0;">
              <?php if ($item['is_verified_seller']): ?>
                <span class="trust-pill trust-pill--seller" style="font-size:.67rem;">🔵 Verified</span>
              <?php endif; ?>
              <?php if (($item['proof_status'] ?? '') === 'verified'): ?>
                <span class="trust-pill trust-pill--verified" style="font-size:.67rem;">✅ Proof</span>
              <?php endif; ?>
              <?php if ($item['blockchain_cert']): ?>
                <span class="trust-pill" style="font-size:.67rem; background:#E8EAF6; color:#3949AB; border:1px solid #C5CAE9;">🔒 Certified</span>
              <?php endif; ?>
            </div>

            <!-- Stars -->
            <?php if ($item['review_count'] > 0): ?>
              <div style="display:flex; align-items:center; gap:.3rem; margin-bottom:.4rem;">
                <span style="color:#F59E0B; font-size:.8rem;">
                  <?= str_repeat('★', $stars) . str_repeat('☆', 5 - $stars) ?>
                </span>
                <span style="font-size:.72rem; color:var(--text-muted);">(<?= $item['review_count'] ?>)</span>
              </div>
            <?php endif; ?>

            <!-- Price -->
            <div style="display:flex; align-items:baseline; gap:.5rem; margin-bottom:.5rem;">
              <span style="font-size:1.05rem; font-weight:800; color:var(--primary);">
                <?= formatPrice((float)$item['price'], $item['currency']) ?>
              </span>
              <?php if ($discount > 0): ?>
                <span style="font-size:.8rem; color:var(--text-muted); text-decoration:line-through;">
                  <?= formatPrice((float)$item['original_price'], $item['currency']) ?>
                </span>
              <?php endif; ?>
            </div>

            <!-- Eco score -->
            <?php if ($item['eco_score'] > 0): ?>
              <div style="display:flex; align-items:center; gap:.4rem; margin-bottom:.6rem;">
                <span style="font-size:.72rem;">🌿</span>
                <div style="flex:1; height:4px; background:var(--border); border-radius:99px; overflow:hidden;">
                  <div style="width:<?= $item['eco_score'] ?>%; height:100%; background:<?= $eco['color'] ?>; border-radius:99px;"></div>
                </div>
                <span style="font-size:.7rem; color:<?= $eco['color'] ?>; font-weight:600;"><?= $eco['label'] ?></span>
              </div>
            <?php endif; ?>

            <!-- Saved date -->
            <p style="font-size:.7rem; color:var(--text-muted); margin-bottom:.75rem;">
              💾 Saved <?= $savedDays === 0 ? 'today' : ($savedDays === 1 ? 'yesterday' : $savedDays . ' days ago') ?>
              <?php if ($item['stock_qty'] <= 5 && $inStock): ?>
                · <span style="color:var(--warning); font-weight:600;">Only <?= $item['stock_qty'] ?> left!</span>
              <?php endif; ?>
            </p>
          </div>

          <!-- Footer actions -->
          <div class="wishlist-card__footer">
            <?php if ($inStock): ?>
              <form method="POST" style="flex:1;">
                <?= csrfField() ?>
                <input type="hidden" name="action"     value="move_to_cart">
                <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                <button type="submit" class="btn btn--primary btn--full btn--sm">
                  🛒 Move to Cart
                </button>
              </form>
              <button class="btn btn--outline-dark btn--sm"
                      onclick="addToCart(<?= $item['id'] ?>)"
                      style="white-space:nowrap;">
                + Add to Cart
              </button>
            <?php else: ?>
              <button class="btn btn--outline-dark btn--full btn--sm" disabled
                      style="opacity:.5; cursor:not-allowed;">
                Out of Stock
              </button>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Bottom actions -->
    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:2rem; flex-wrap:wrap; gap:1rem;">
      <a href="<?= url('pages/search.php') ?>" style="font-size:.875rem; color:var(--accent);">
        ← Continue Shopping
      </a>
      <a href="<?= url('pages/cart.php') ?>" class="btn btn--outline-dark">
        🛒 View Cart
      </a>
    </div>
  <?php endif; ?>
</div>

<style>
/* ── Wishlist Grid ── */
.wishlist-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
  gap: 1.25rem;
}

/* ── Wishlist Card ── */
.wishlist-card {
  background: #fff;
  border-radius: var(--radius-lg);
  border: 1px solid var(--border);
  overflow: hidden;
  display: flex;
  flex-direction: column;
  transition: box-shadow var(--transition), transform var(--transition);
}
.wishlist-card:hover {
  box-shadow: var(--shadow);
  transform: translateY(-2px);
}
.wishlist-card--outofstock {
  opacity: .75;
  filter: grayscale(.3);
}

/* Image area */
.wishlist-card__img {
  position: relative;
  aspect-ratio: 1;
  background: var(--bg);
  overflow: hidden;
}
.wishlist-card__img img {
  width: 100%; height: 100%;
  object-fit: cover;
  transition: transform .4s ease;
}
.wishlist-card:hover .wishlist-card__img img { transform: scale(1.04); }

.wishlist-card__badges {
  position: absolute; top: .5rem; left: .5rem;
  display: flex; flex-direction: column; gap: .3rem;
}

.wishlist-card__remove-form { position: absolute; top: .5rem; right: .5rem; }
.wishlist-remove-btn {
  width: 28px; height: 28px; border-radius: 99px;
  background: rgba(255,255,255,.92); color: #666;
  font-size: .75rem; font-weight: 700;
  border: 1px solid rgba(0,0,0,.1);
  cursor: pointer; display: flex; align-items: center; justify-content: center;
  transition: background var(--transition), color var(--transition);
  backdrop-filter: blur(4px);
}
.wishlist-remove-btn:hover { background: var(--danger); color: #fff; }

/* Body */
.wishlist-card__body { padding: 1rem; flex: 1; }
.wishlist-card__name {
  font-weight: 600; font-size: .9rem; color: var(--primary);
  display: -webkit-box; -webkit-line-clamp: 2;
  -webkit-box-orient: vertical; overflow: hidden;
  margin-bottom: .35rem; line-height: 1.4;
}
.wishlist-card__name:hover { color: var(--accent); }

/* Footer */
.wishlist-card__footer {
  padding: .85rem 1rem;
  border-top: 1px solid var(--border);
  display: flex; gap: .5rem;
  background: var(--bg);
}

@media (max-width: 480px) {
  .wishlist-grid { grid-template-columns: 1fr 1fr; gap: .75rem; }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
