<?php
// pages/cart.php — Shopping Cart
require_once __DIR__ . '/../includes/bootstrap.php';

$db     = getDB();
$user   = currentUser();

// ── NEW: Block Admins & Sellers from buying ───────────────────
if ($user && in_array($user['role'], ['seller', 'admin'])) {
  flashError('Sellers and Admins cannot make purchases. Please use a customer account.');
  header('Location: ' . url('pages/dashboard.php'));
  exit;
}

// ── Handle POST actions (remove, update) ──────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  requireLogin();
  verifyCsrf();

  $action    = $_POST['action']     ?? '';
  $productId = (int)($_POST['product_id'] ?? 0);
  $qty       = (int)($_POST['quantity']   ?? 1);
  $userId    = $_SESSION['user_id'];

  switch ($action) {
    case 'remove':
      $db->prepare("DELETE FROM cart_items WHERE user_id=? AND product_id=?")
        ->execute([$userId, $productId]);
      flashSuccess('Item removed from cart.');
      break;

    case 'update':
      if ($qty <= 0) {
        $db->prepare("DELETE FROM cart_items WHERE user_id=? AND product_id=?")
          ->execute([$userId, $productId]);
      } else {
        $db->prepare("UPDATE cart_items SET quantity=? WHERE user_id=? AND product_id=?")
          ->execute([$qty, $userId, $productId]);
      }
      break;

    case 'clear':
      $db->prepare("DELETE FROM cart_items WHERE user_id=?")->execute([$userId]);
      flashInfo('Cart cleared.');
      break;
  }

  redirect('pages/cart.php');
}

// ── Fetch cart items ──────────────────────────────────────────
$cartItems = [];
$subtotal  = 0;
$ecoTotal  = 0;
$carbonTotal = 0;

if ($user) {
  $stmt = $db->prepare("
        SELECT ci.quantity, ci.product_id,
               p.name, p.price, p.currency, p.images_json,
               p.eco_score, p.carbon_footprint, p.is_local,
               p.stock_qty, p.slug,
               p.blockchain_cert, p.proof_status,
               u.name AS seller_name, u.is_verified_seller,
               c.name AS category_name
        FROM cart_items ci
        JOIN products p  ON ci.product_id = p.id
        JOIN users u     ON p.seller_id   = u.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE ci.user_id = ? AND p.status = 'active'
        ORDER BY ci.added_at DESC
    ");
  $stmt->execute([$user['id']]);
  $cartItems = $stmt->fetchAll();

  foreach ($cartItems as $item) {
    $lineTotal    = $item['price'] * $item['quantity'];
    $subtotal    += $lineTotal;
    $ecoTotal    += $item['eco_score'] * $item['quantity'];
    $carbonTotal += ($item['carbon_footprint'] ?? 0) * $item['quantity'];
  }
}

$itemCount   = array_sum(array_column($cartItems, 'quantity'));
$avgEco      = $itemCount > 0 ? round($ecoTotal / $itemCount) : 0;
$deliveryFee = $subtotal > 5000 ? 0 : 200; // Free delivery over KSh 5,000
$total       = $subtotal + $deliveryFee;
$ecoLabel    = ecoScoreLabel($avgEco);

$pageTitle = 'Shopping Cart';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="padding-top:2rem; padding-bottom:4rem;">

  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:2rem; flex-wrap:wrap; gap:1rem;">
    <div>
      <h1 style="font-size:1.5rem; font-weight:800; color:var(--primary);">
        🛒 Shopping Cart
        <?php if ($itemCount > 0): ?>
          <span style="font-size:1rem; font-weight:400; color:var(--text-muted);">(<?= $itemCount ?> item<?= $itemCount != 1 ? 's' : '' ?>)</span>
        <?php endif; ?>
      </h1>
    </div>
    <?php if (!empty($cartItems)): ?>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="clear">
        <button type="submit" class="btn btn--outline-dark btn--sm"
          onclick="return confirm('Clear your entire cart?')">
          🗑️ Clear Cart
        </button>
      </form>
    <?php endif; ?>
  </div>

  <?php if (empty($cartItems)): ?>
    <div style="text-align:center; padding:5rem 2rem; background:#fff; border-radius:var(--radius-lg); border:1px solid var(--border);">
      <div style="font-size:5rem; margin-bottom:1.25rem;">🛒</div>
      <h2 style="font-size:1.4rem; font-weight:700; color:var(--primary); margin-bottom:.5rem;">Your cart is empty</h2>
      <p style="color:var(--text-muted); margin-bottom:2rem; max-width:380px; margin-left:auto; margin-right:auto;">
        Looks like you haven't added anything yet. Explore our products and find something you love.
      </p>
      <a href="<?= url('pages/search.php') ?>" class="btn btn--primary btn--lg">🛍️ Start Shopping</a>
      <?php if (!$user): ?>
        <p style="margin-top:1.5rem; font-size:.875rem; color:var(--text-muted);">
          Already have an account? <a href="<?= url('pages/login.php') ?>" style="color:var(--accent);">Sign in</a> to see your saved cart.
        </p>
      <?php endif; ?>
    </div>

  <?php else: ?>
    <div class="cart-layout">

      <div class="cart-items-col">

        <?php foreach ($cartItems as $item):
          $image    = getProductImage($item);
          $lineTotal = $item['price'] * $item['quantity'];
          $eco      = ecoScoreLabel((int)$item['eco_score']);
          $lowStock = $item['stock_qty'] <= 5 && $item['stock_qty'] > 0;
        ?>
          <div class="cart-item" id="cart-item-<?= $item['product_id'] ?>">

            <div class="cart-item__img">
              <a href="<?= url('pages/product.php?id=' . $item['product_id']) ?>">
                <img src="<?= e($image) ?>" alt="<?= e($item['name']) ?>">
              </a>
            </div>

            <div class="cart-item__details">
              <a href="<?= url('pages/product.php?id=' . $item['product_id']) ?>"
                class="cart-item__name"><?= e($item['name']) ?></a>

              <div class="cart-item__meta">
                <span style="color:var(--text-muted); font-size:.78rem;"><?= e($item['category_name'] ?? '') ?></span>
                <?php if ($item['is_verified_seller']): ?>
                  <span class="trust-pill trust-pill--seller" style="font-size:.68rem;">🔵 Verified Seller</span>
                <?php endif; ?>
                <?php if (!empty($item['proof_status']) && $item['proof_status'] === 'verified'): ?>
                  <span class="trust-pill trust-pill--verified" style="font-size:.68rem;">✅ Proof Verified</span>
                <?php endif; ?>
              </div>

              <?php if ($item['eco_score'] > 0): ?>
                <div style="display:flex; align-items:center; gap:.4rem; margin-top:.35rem;">
                  <span style="font-size:.72rem; color:var(--accent);">🌿</span>
                  <div style="width:60px; height:4px; background:var(--border); border-radius:99px; overflow:hidden;">
                    <div style="width:<?= $item['eco_score'] ?>%; height:100%; background:<?= $eco['color'] ?>; border-radius:99px;"></div>
                  </div>
                  <span style="font-size:.72rem; color:<?= $eco['color'] ?>; font-weight:600;"><?= $eco['label'] ?></span>
                </div>
              <?php endif; ?>

              <?php if ($lowStock): ?>
                <p style="font-size:.75rem; color:var(--warning); margin-top:.35rem; font-weight:600;">
                  ⚠️ Only <?= $item['stock_qty'] ?> left in stock!
                </p>
              <?php endif; ?>
            </div>

            <div class="cart-item__qty">
              <form method="POST" class="qty-form">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="product_id" value="<?= $item['product_id'] ?>">
                <div class="qty-control">
                  <button type="button" class="cart-qty-minus"
                    onclick="changeQty(this, -1, <?= $item['product_id'] ?>, <?= $item['stock_qty'] ?>)">−</button>
                  <input type="number" name="quantity" class="qty-input"
                    value="<?= $item['quantity'] ?>" min="1" max="<?= $item['stock_qty'] ?>"
                    onchange="submitQtyForm(this)"
                    id="qty-<?= $item['product_id'] ?>">
                  <button type="button" class="cart-qty-plus"
                    onclick="changeQty(this, 1, <?= $item['product_id'] ?>, <?= $item['stock_qty'] ?>)">+</button>
                </div>
              </form>
            </div>

            <div class="cart-item__price">
              <span class="cart-item__total"><?= formatPrice($lineTotal, $item['currency']) ?></span>
              <span class="cart-item__unit">@ <?= formatPrice((float)$item['price'], $item['currency']) ?> each</span>
            </div>

            <div class="cart-item__remove">
              <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="product_id" value="<?= $item['product_id'] ?>">
                <button type="submit" class="remove-btn" title="Remove item" aria-label="Remove <?= e($item['name']) ?>">
                  ✕
                </button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>

        <div style="margin-top:1.25rem;">
          <a href="<?= url('pages/search.php') ?>" style="font-size:.875rem; color:var(--accent); display:inline-flex; align-items:center; gap:.3rem;">
            ← Continue Shopping
          </a>
        </div>
      </div>

      <div class="cart-summary-col">

        <?php if ($avgEco > 0): ?>
          <div class="eco-impact-card">
            <div style="display:flex; align-items:center; gap:.75rem; margin-bottom:1rem;">
              <span style="font-size:2rem;">🌍</span>
              <div>
                <strong style="display:block; font-size:.95rem;">Cart Eco Impact</strong>
                <span style="font-size:.78rem; opacity:.85;">Average eco score across your items</span>
              </div>
            </div>
            <div style="display:flex; align-items:center; gap:.75rem; margin-bottom:.6rem;">
              <div style="flex:1; height:10px; background:rgba(255,255,255,.25); border-radius:99px; overflow:hidden;">
                <div style="width:<?= $avgEco ?>%; height:100%; background:#fff; border-radius:99px; transition:.5s;"></div>
              </div>
              <span style="font-weight:800; font-size:1.1rem;"><?= $avgEco ?>/100</span>
            </div>
            <div style="display:flex; justify-content:space-between; font-size:.78rem; opacity:.85;">
              <span style="background:rgba(255,255,255,.15); padding:.2rem .6rem; border-radius:99px;">
                <?= $ecoLabel['label'] ?> Cart
              </span>
              <?php if ($carbonTotal > 0): ?>
                <span>🌱 <?= number_format($carbonTotal, 1) ?>kg CO₂ total</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="summary-card">
          <h3 class="summary-title">Order Summary</h3>

          <div class="summary-row">
            <span>Subtotal (<?= $itemCount ?> item<?= $itemCount != 1 ? 's' : '' ?>)</span>
            <span><?= formatPrice($subtotal) ?></span>
          </div>

          <div class="summary-row">
            <span>
              Delivery
              <?php if ($deliveryFee === 0): ?>
                <span style="font-size:.72rem; background:#E8F5E9; color:#2E7D32; padding:.1rem .4rem; border-radius:3px; margin-left:.3rem;">FREE</span>
              <?php endif; ?>
            </span>
            <span><?= $deliveryFee === 0 ? 'Free' : formatPrice($deliveryFee) ?></span>
          </div>

          <?php
          // Delivery estimate
          $buyerCity = $user['region'] ?? '';
          $estimate  = getCartDeliveryEstimate($cartItems, $buyerCity);
          ?>
          <div style="margin:-.25rem 0 .75rem; padding:.65rem .85rem; background:#F1F8E9; border-radius:var(--radius); border:1px solid #C8E6C9; font-size:.8rem;">
            <div style="display:flex; align-items:center; gap:.5rem; margin-bottom:.25rem;">
              <span><?= $estimate['icon'] ?></span>
              <strong style="color:#1B5E20;">Estimated Delivery</strong>
            </div>
            <p style="color:#2E7D32; margin:0;">
              <?= $estimate['label'] ?>
              <?php if ($buyerCity): ?>
                · Arrives by <strong><?= $estimate['date_max'] ?></strong>
              <?php endif; ?>
            </p>
            <?php if (!$buyerCity): ?>
              <p style="color:#388E3C; font-size:.75rem; margin:.2rem 0 0;">Enter your city at checkout for exact dates</p>
            <?php endif; ?>
          </div>

          <div class="summary-divider"></div>

          <div class="summary-row summary-row--total">
            <span>Total</span>
            <span><?= formatPrice($total) ?></span>
          </div>

          <div style="display:flex; align-items:center; gap:.6rem; padding:.75rem; background:#F1F8E9; border-radius:var(--radius); margin-bottom:1.25rem; border:1px solid #C8E6C9;">
            <span style="font-size:1.3rem;">📱</span>
            <div>
              <strong style="font-size:.82rem; color:#1B5E20; display:block;">Pay with M-Pesa</strong>
              <span style="font-size:.75rem; color:#388E3C;">STK Push sent to your phone</span>
            </div>
          </div>

          <a href="<?= url('pages/checkout.php') ?>" class="btn btn--primary btn--full btn--lg"
            style="font-size:1rem; padding:.875rem;">
            📱 Proceed to Checkout
          </a>

          <div style="display:flex; justify-content:center; gap:1.5rem; margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--border);">
            <div style="text-align:center; font-size:.72rem; color:var(--text-muted);">
              <div style="font-size:1.1rem; margin-bottom:.2rem;">🔒</div>Secure Checkout
            </div>
            <div style="text-align:center; font-size:.72rem; color:var(--text-muted);">
              <div style="font-size:1.1rem; margin-bottom:.2rem;">↩️</div>Easy Returns
            </div>
            <div style="text-align:center; font-size:.72rem; color:var(--text-muted);">
              <div style="font-size:1.1rem; margin-bottom:.2rem;">🌿</div>Eco Verified
            </div>
          </div>
        </div>

        <?php
        $catIds = array_unique(array_column($cartItems, 'category_name'));
        if (!empty($catIds)) {
          $related = $db->prepare("
                SELECT p.*, c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.status = 'active'
                AND p.id NOT IN (" . implode(',', array_column($cartItems, 'product_id')) . ")
                ORDER BY RAND() LIMIT 3
            ");
          $related->execute();
          $suggestions = $related->fetchAll();
        }
        ?>
        <?php if (!empty($suggestions)): ?>
          <div class="summary-card" style="padding:1.25rem;">
            <h4 style="font-size:.875rem; font-weight:700; color:var(--primary); margin-bottom:1rem;">You might also like</h4>
            <div style="display:flex; flex-direction:column; gap:.75rem;">
              <?php foreach ($suggestions as $sg): ?>
                <div style="display:flex; gap:.75rem; align-items:center;">
                  <img src="<?= e(getProductImage($sg)) ?>"
                    style="width:48px; height:48px; border-radius:var(--radius); object-fit:cover; flex-shrink:0; border:1px solid var(--border);">
                  <div style="flex:1; min-width:0;">
                    <a href="<?= url('pages/product.php?id=' . $sg['id']) ?>"
                      style="font-size:.8rem; font-weight:500; color:var(--primary); display:block;
                              white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                      <?= e($sg['name']) ?>
                    </a>
                    <span style="font-size:.78rem; color:var(--accent); font-weight:600;">
                      <?= formatPrice((float)$sg['price'], $sg['currency']) ?>
                    </span>
                  </div>
                  <button onclick="addToCart(<?= $sg['id'] ?>)"
                    class="btn btn--primary btn--sm" style="flex-shrink:0; padding:.3rem .65rem; font-size:.75rem;">
                    + Add
                  </button>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

      </div>
    </div>
  <?php endif; ?>
</div>

<style>
  /* ── Cart Layout ── */
  .cart-layout {
    display: grid;
    grid-template-columns: 1fr 340px;
    gap: 2rem;
    align-items: start;
  }

  /* ── Cart Item ── */
  .cart-item {
    display: grid;
    grid-template-columns: 90px 1fr auto auto auto;
    gap: 1rem;
    align-items: center;
    background: #fff;
    border-radius: var(--radius-lg);
    padding: 1.25rem;
    border: 1px solid var(--border);
    margin-bottom: .85rem;
    transition: box-shadow var(--transition);
  }

  .cart-item:hover {
    box-shadow: var(--shadow);
  }

  .cart-item__img {
    width: 90px;
    height: 90px;
    border-radius: var(--radius);
    overflow: hidden;
    background: var(--bg);
    border: 1px solid var(--border);
    flex-shrink: 0;
  }

  .cart-item__img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .3s;
  }

  .cart-item:hover .cart-item__img img {
    transform: scale(1.05);
  }

  .cart-item__name {
    font-weight: 600;
    font-size: .925rem;
    color: var(--primary);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    margin-bottom: .35rem;
    display: block;
  }

  .cart-item__name:hover {
    color: var(--accent);
  }

  .cart-item__meta {
    display: flex;
    align-items: center;
    gap: .4rem;
    flex-wrap: wrap;
    margin-top: .25rem;
  }

  .cart-item__qty {
    display: flex;
    justify-content: center;
  }

  .qty-form {
    display: flex;
  }

  .qty-control {
    display: flex;
    align-items: center;
    border: 1.5px solid var(--border);
    border-radius: var(--radius);
    overflow: hidden;
    background: #fff;
  }

  /* Updated button classes */
  .cart-qty-minus,
  .cart-qty-plus {
    width: 34px;
    height: 38px;
    background: var(--bg);
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--primary);
    border: none;
    cursor: pointer;
    transition: background var(--transition);
  }

  .cart-qty-minus:hover,
  .cart-qty-plus:hover {
    background: #E8EAF6;
  }

  .qty-input {
    width: 44px;
    text-align: center;
    border: none;
    outline: none;
    font-size: .9rem;
    font-weight: 700;
    color: var(--primary);
    -moz-appearance: textfield;
  }

  .qty-input::-webkit-inner-spin-button,
  .qty-input::-webkit-outer-spin-button {
    -webkit-appearance: none;
  }

  .cart-item__price {
    text-align: right;
    min-width: 90px;
  }

  .cart-item__total {
    display: block;
    font-weight: 800;
    font-size: 1rem;
    color: var(--primary);
  }

  .cart-item__unit {
    display: block;
    font-size: .72rem;
    color: var(--text-muted);
    margin-top: .2rem;
  }

  .remove-btn {
    width: 30px;
    height: 30px;
    border-radius: 99px;
    background: #FFF5F5;
    color: var(--danger);
    font-size: .8rem;
    font-weight: 700;
    border: 1px solid #FFCDD2;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background var(--transition), transform var(--transition);
  }

  .remove-btn:hover {
    background: var(--danger);
    color: #fff;
    transform: scale(1.1);
  }

  /* ── Summary ── */
  .cart-summary-col {
    position: sticky;
    top: calc(var(--nav-h) + var(--cat-h) + 1rem);
  }

  .eco-impact-card {
    background: linear-gradient(135deg, #1B5E20, #2E7D32);
    color: #fff;
    border-radius: var(--radius-lg);
    padding: 1.25rem;
    margin-bottom: 1rem;
  }

  .summary-card {
    background: #fff;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    padding: 1.5rem;
    margin-bottom: 1rem;
  }

  .summary-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 1.25rem;
  }

  .summary-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: .875rem;
    color: var(--text);
    margin-bottom: .75rem;
  }

  .summary-divider {
    border: none;
    border-top: 1.5px solid var(--border);
    margin: 1rem 0;
  }

  .summary-row--total {
    font-size: 1.1rem;
    font-weight: 800;
    color: var(--primary);
  }

  @media (max-width: 900px) {
    .cart-layout {
      grid-template-columns: 1fr;
    }

    .cart-summary-col {
      position: static;
    }
  }

  @media (max-width: 640px) {
    .cart-item {
      grid-template-columns: 70px 1fr;
      grid-template-rows: auto auto auto;
    }

    .cart-item__qty {
      grid-column: 2;
    }

    .cart-item__price {
      grid-column: 1;
      grid-row: 3;
    }

    .cart-item__remove {
      grid-column: 2;
      grid-row: 3;
      justify-self: end;
    }
  }
</style>

<script>
  // ── Change qty and auto-submit ────────────────────────────────
  function changeQty(btn, delta, productId, maxStock) {
    const input = document.getElementById('qty-' + productId);
    let val = parseInt(input.value) + delta;
    val = Math.max(1, Math.min(val, maxStock));
    input.value = val;
    submitQtyForm(input);
  }

  function submitQtyForm(input) {
    // Debounce — wait 600ms after last change before submitting
    clearTimeout(input._timer);
    input._timer = setTimeout(() => {
      input.closest('form').submit();
    }, 600);
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>