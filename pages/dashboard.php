<?php
// pages/dashboard.php 
$skipMainClose = true;
require_once __DIR__ . '/../includes/bootstrap.php';

requireLogin();

if (!in_array($_SESSION['user_role'] ?? '', ['seller', 'admin'])) {
  flashError('You need a seller account to access the dashboard.');
  redirect('pages/account.php');
}

$db     = getDB();
$userId = $_SESSION['user_id'];

// ── HANDLE RETURN APPROVALS / REJECTIONS ───────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['approve_return', 'reject_return'])) {
  verifyCsrf();
  $returnId = (int)$_POST['return_id'];
  $newStatus = $_POST['action'] === 'approve_return' ? 'approved' : 'rejected';

  // Security check to ensure this seller actually owns the product being returned
  $check = $db->prepare("
        SELECT r.id FROM return_requests r
        JOIN order_items oi ON r.order_id = oi.order_id
        JOIN products p ON oi.product_id = p.id
        WHERE r.id = ? AND p.seller_id = ?
    ");
  $check->execute([$returnId, $userId]);

  if ($check->fetch()) {
    $db->prepare("UPDATE return_requests SET status = ? WHERE id = ?")->execute([$newStatus, $returnId]);
    flashSuccess("Return request has been successfully {$newStatus}.");
    redirect('pages/dashboard.php#returns');
  }
}

// ── Stats ─────────────────────────────────────────────────────
$_isAdmin = ($_SESSION['user_role'] ?? '') === 'admin';
$_sellerFilter = $_isAdmin ? '' : "WHERE p.seller_id = $userId";
$_sellerJoin   = $_isAdmin ? '' : "AND pp.seller_id = $userId";
$stats = $db->query("
    SELECT
        COUNT(DISTINCT p.id)                                        AS total_products,
        COUNT(DISTINCT CASE WHEN p.status='active' THEN p.id END)  AS active_products,
        COALESCE(SUM(p.view_count), 0)                             AS total_views,
        COALESCE(
            (SELECT SUM(oi.unit_price * oi.quantity)
             FROM order_items oi
             JOIN orders o ON oi.order_id = o.id
             JOIN products pp ON oi.product_id = pp.id
             WHERE o.status != 'cancelled' $_sellerJoin), 0
        ) AS total_revenue,
        COALESCE(
            (SELECT COUNT(DISTINCT o.id)
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             JOIN products pp ON oi.product_id = pp.id
             WHERE 1=1 $_sellerJoin), 0
        ) AS total_orders,
        COALESCE(
            (SELECT ROUND(AVG(r.rating),1)
             FROM reviews r
             JOIN products pp ON r.product_id = pp.id
             WHERE r.is_hidden = 0 $_sellerJoin), 0
        ) AS avg_rating
    FROM products p $_sellerFilter
");
$s = $stats->fetch();

// ── Recent Products ───────────────────────────────────────────
if ($_isAdmin) {
  $products = $db->query("
        SELECT p.*, p.id AS id, c.name AS cat_name, u.name AS seller_name,
               COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.is_hidden=0), 0) AS avg_rating,
               COALESCE((SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id), 0) AS review_count
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN users u ON p.seller_id = u.id
        ORDER BY p.created_at DESC
    ");
} else {
  $products = $db->prepare("
        SELECT p.*, p.id AS id, c.name AS cat_name, u.name AS seller_name,
               COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.is_hidden=0), 0) AS avg_rating,
               COALESCE((SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id), 0) AS review_count
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN users u ON p.seller_id = u.id
        WHERE p.seller_id = ?
        ORDER BY p.created_at DESC
    ");
  $products->execute([$userId]);
}
$myProducts = $products->fetchAll();

$categories = $db->query("SELECT * FROM categories ORDER BY sort_order")->fetchAll();
$pageTitle = 'Seller Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
  .dash-layout {
    display: grid;
    grid-template-columns: 240px 1fr;
    min-height: calc(100vh - var(--nav-h) - var(--cat-h));
  }

  .dash-sidebar {
    background: var(--primary);
    color: #fff;
    padding: 1.5rem 1rem;
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    position: sticky;
    top: calc(var(--nav-h) + var(--cat-h));
    height: calc(100vh - var(--nav-h) - var(--cat-h));
    overflow-y: auto;
  }

  .dash-profile {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .75rem;
    background: rgba(255, 255, 255, .08);
    border-radius: var(--radius);
  }

  .dash-avatar {
    width: 42px;
    height: 42px;
    background: var(--accent-light);
    border-radius: 99px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    font-weight: 800;
    flex-shrink: 0;
  }

  .dash-profile strong {
    display: block;
    font-size: .9rem;
  }

  .dash-role {
    font-size: .72rem;
    opacity: .7;
  }

  .dash-nav {
    display: flex;
    flex-direction: column;
    gap: .25rem;
    flex: 1;
  }

  .dash-nav__link {
    display: block;
    padding: .65rem .85rem;
    border-radius: var(--radius);
    font-size: .875rem;
    color: rgba(255, 255, 255, .8);
    transition: background var(--transition);
  }

  .dash-nav__link:hover {
    background: rgba(255, 255, 255, .12);
    color: #fff;
  }

  .dash-nav__link.active {
    background: rgba(255, 255, 255, .18);
    color: #fff;
    font-weight: 600;
  }

  .dash-main {
    padding: 2rem;
    background: var(--bg);
  }

  .dash-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 2rem;
    gap: 1rem;
    flex-wrap: wrap;
  }

  .dash-title {
    font-size: 1.5rem;
    font-weight: 800;
    color: var(--primary);
  }

  .dash-sub {
    color: var(--text-muted);
    font-size: .875rem;
    margin-top: .25rem;
  }

  .dash-tab {
    display: none;
  }

  .dash-tab.active {
    display: block;
    animation: fadeIn .25s ease;
  }

  @keyframes fadeIn {
    from {
      opacity: 0;
      transform: translateY(6px)
    }

    to {
      opacity: 1;
      transform: translateY(0)
    }
  }

  .stat-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 1.25rem;
    margin-bottom: 2rem;
  }

  .stat-card {
    padding: 1.5rem;
    border-radius: var(--radius-lg);
    color: #fff;
    position: relative;
    overflow: hidden;
  }

  .stat-card::after {
    content: '';
    position: absolute;
    right: -1rem;
    top: -1rem;
    width: 80px;
    height: 80px;
    border-radius: 99px;
    background: rgba(255, 255, 255, .08);
  }

  .stat-card--blue {
    background: linear-gradient(135deg, #1E3A5F, #2D5986);
  }

  .stat-card--green {
    background: linear-gradient(135deg, #1B5E20, #2E7D32);
  }

  .stat-card--orange {
    background: linear-gradient(135deg, #E65100, #F57F17);
  }

  .stat-card--purple {
    background: linear-gradient(135deg, #4A148C, #7B1FA2);
  }

  .stat-icon {
    font-size: 1.6rem;
    margin-bottom: .5rem;
  }

  .stat-value {
    font-size: 1.6rem;
    font-weight: 800;
    line-height: 1;
    margin-bottom: .3rem;
  }

  .stat-label {
    font-size: .82rem;
    opacity: .9;
    font-weight: 500;
  }

  .stat-sub {
    font-size: .75rem;
    opacity: .7;
    margin-top: .2rem;
  }

  .dash-card {
    background: #fff;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    overflow: hidden;
    margin-bottom: 1.25rem;
  }

  .dash-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--border);
  }

  .dash-card__header h3 {
    font-size: 1rem;
    font-weight: 700;
    color: var(--primary);
  }

  .dash-table {
    width: 100%;
    border-collapse: collapse;
    font-size: .875rem;
  }

  .dash-table thead tr {
    background: var(--bg);
  }

  .dash-table th {
    padding: .75rem 1rem;
    text-align: left;
    font-size: .78rem;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: var(--text-muted);
    font-weight: 600;
    border-bottom: 1px solid var(--border);
    white-space: nowrap;
  }

  .dash-table td {
    padding: .85rem 1rem;
    border-bottom: 1px solid var(--border);
    vertical-align: middle;
  }

  .dash-table tbody tr:last-child td {
    border-bottom: none;
  }

  .dash-table tbody tr:hover {
    background: #FAFAFA;
  }

  .status-pill {
    display: inline-block;
    padding: .2rem .7rem;
    border-radius: 99px;
    font-size: .72rem;
    font-weight: 700;
    text-transform: capitalize;
  }

  .status-pill--active {
    background: #E8F5E9;
    color: #2E7D32;
  }

  .status-pill--inactive {
    background: #F5F5F5;
    color: #757575;
  }

  .status-pill--pending {
    background: #FFF8E1;
    color: #F57F17;
  }

  .status-pill--paid {
    background: #E8F5E9;
    color: #2E7D32;
  }

  .status-pill--processing {
    background: #E3F2FD;
    color: #1565C0;
  }

  .status-pill--shipped {
    background: #EDE7F6;
    color: #4527A0;
  }

  .status-pill--delivered {
    background: #E8F5E9;
    color: #1B5E20;
  }

  .status-pill--cancelled,
  .status-pill--rejected {
    background: #FFEBEE;
    color: #C62828;
  }

  .status-pill--approved {
    background: #E8F5E9;
    color: #2E7D32;
  }

  .product-list {
    display: flex;
    flex-direction: column;
    gap: .75rem;
  }

  .product-row {
    background: #fff;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    display: grid;
    grid-template-columns: 60px 1fr auto auto auto auto;
    align-items: center;
    gap: 1rem;
    padding: .85rem 1.25rem;
    transition: box-shadow var(--transition);
  }

  .product-row:hover {
    box-shadow: var(--shadow);
  }

  .product-row__img {
    width: 54px;
    height: 54px;
    border-radius: var(--radius);
    overflow: hidden;
    background: var(--bg);
    flex-shrink: 0;
  }

  .product-row__img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .product-row__name {
    font-weight: 600;
    color: var(--primary);
    font-size: .9rem;
    display: block;
    margin-bottom: .25rem;
  }

  .product-row__meta {
    display: flex;
    align-items: center;
    gap: .5rem;
    font-size: .75rem;
    color: var(--text-muted);
  }

  .product-row__price {
    font-weight: 700;
    color: var(--primary);
    white-space: nowrap;
  }

  .product-row__actions {
    display: flex;
    gap: .4rem;
  }

  .form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.5rem;
    margin-bottom: 1rem;
  }

  .form-section-title {
    font-size: .82rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--text-muted);
    margin-bottom: 1rem;
    padding-bottom: .5rem;
    border-bottom: 1px solid var(--border);
  }

  .upload-zone {
    border: 2px dashed var(--border);
    border-radius: var(--radius-lg);
    padding: 2rem;
    text-align: center;
    cursor: pointer;
    transition: border-color var(--transition), background var(--transition);
  }

  .upload-zone:hover {
    border-color: var(--accent);
    background: #F1F8E9;
  }

  .toggle-label {
    display: flex;
    align-items: center;
    gap: .75rem;
    cursor: pointer;
    font-size: .875rem;
  }

  .toggle-input {
    display: none;
  }

  .toggle-track {
    width: 40px;
    height: 22px;
    background: var(--border);
    border-radius: 99px;
    position: relative;
    flex-shrink: 0;
    transition: background .2s;
  }

  .toggle-track::after {
    content: '';
    position: absolute;
    top: 3px;
    left: 3px;
    width: 16px;
    height: 16px;
    border-radius: 99px;
    background: #fff;
    transition: transform .2s;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .2);
  }

  .toggle-input:checked+.toggle-track {
    background: var(--accent);
  }

  .toggle-input:checked+.toggle-track::after {
    transform: translateX(18px);
  }

  .empty-state {
    text-align: center;
    padding: 3rem 2rem;
    background: #fff;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
  }

  .empty-state h3 {
    color: var(--primary);
    margin: .75rem 0 .5rem;
    font-size: 1.1rem;
  }

  .empty-state p {
    color: var(--text-muted);
    font-size: .9rem;
  }

  @media(max-width:1024px) {
    .stat-grid {
      grid-template-columns: 1fr 1fr;
    }
  }

  @media(max-width:768px) {
    .dash-layout {
      grid-template-columns: 1fr;
    }

    .dash-sidebar {
      position: static;
      height: auto;
      flex-direction: row;
      flex-wrap: wrap;
      padding: 1rem;
    }

    .dash-nav {
      flex-direction: row;
      flex-wrap: wrap;
    }

    .form-grid {
      grid-template-columns: 1fr;
    }

    .product-row {
      grid-template-columns: 54px 1fr;
    }

    .product-row>*:not(:nth-child(1)):not(:nth-child(2)) {
      display: none;
    }
  }
</style>

</main>
<div class="dash-layout">

  <aside class="dash-sidebar">
    <div class="dash-profile">
      <div class="dash-avatar"><?= mb_strtoupper(mb_substr($_SESSION['user_name'], 0, 1)) ?></div>
      <div>
        <strong><?= e($_SESSION['user_name']) ?></strong>
        <span class="dash-role"><?= $_SESSION['user_role'] === 'admin' ? '🛡️ Admin' : '🏪 Seller' ?></span>
      </div>
    </div>

    <nav class="dash-nav">
      <a href="#overview" class="dash-nav__link active" onclick="showTab('overview',this)">📊 Overview</a>
      <a href="#products" class="dash-nav__link" onclick="showTab('products',this)">📦 My Products</a>
      <a href="#add-product" class="dash-nav__link" onclick="showTab('add-product',this)">➕ Add Product</a>
      <a href="#orders" class="dash-nav__link" onclick="showTab('orders',this)">🛒 Orders</a>
      <a href="#returns" class="dash-nav__link" onclick="showTab('returns',this)">🔙 Returns</a>
      <a href="<?= url('pages/seller-verify.php') ?>" class="dash-nav__link">🏅 Get Verified</a>
      <?php if ($_SESSION['user_role'] === 'admin'): ?>
        <a href="<?= url('pages/admin-verify.php') ?>" class="dash-nav__link">🔐 Verify Queue</a>
      <?php endif; ?>
      <a href="<?= url() ?>" class="dash-nav__link" style="margin-top:auto; color:rgba(255,255,255,.6);">← Back to Store</a>
    </nav>
  </aside>

  <div class="dash-main">

    <div id="tab-overview" class="dash-tab active">
      <div class="dash-header">
        <div>
          <h1 class="dash-title">Welcome back, <?= e(explode(' ', $_SESSION['user_name'])[0]) ?> 👋</h1>
          <p class="dash-sub">Here's how your store is performing</p>
        </div>
        <button class="btn btn--primary" onclick="showTab('add-product', document.querySelector('[onclick*=add-product]'))">
          ➕ Add Product
        </button>
      </div>

      <div class="stat-grid">
        <div class="stat-card stat-card--blue">
          <div class="stat-icon">📦</div>
          <div class="stat-value"><?= $s['active_products'] ?></div>
          <div class="stat-label">Active Products</div>
          <div class="stat-sub"><?= $s['total_products'] ?> total listed</div>
        </div>
        <div class="stat-card stat-card--green">
          <div class="stat-icon">💰</div>
          <div class="stat-value"><?= formatPrice((float)$s['total_revenue']) ?></div>
          <div class="stat-label">Total Revenue</div>
          <div class="stat-sub"><?= $s['total_orders'] ?> orders</div>
        </div>
        <div class="stat-card stat-card--orange">
          <div class="stat-icon">👁️</div>
          <div class="stat-value"><?= number_format($s['total_views']) ?></div>
          <div class="stat-label">Product Views</div>
          <div class="stat-sub">All time</div>
        </div>
        <div class="stat-card stat-card--purple">
          <div class="stat-icon">⭐</div>
          <div class="stat-value"><?= $s['avg_rating'] > 0 ? number_format((float)$s['avg_rating'], 1) : '—' ?></div>
          <div class="stat-label">Avg Rating</div>
          <div class="stat-sub">From verified reviews</div>
        </div>
      </div>

      <?php if ($s['total_products'] == 0): ?>
        <div class="empty-state">
          <div style="font-size:3.5rem; margin-bottom:1rem;">🏪</div>
          <h3>Your store is ready — add your first product!</h3>
          <p>List products in under 2 minutes. Set eco scores to attract green shoppers.</p>
          <button class="btn btn--primary btn--lg" style="margin-top:1rem;" onclick="showTab('add-product', document.querySelector('[onclick*=add-product]'))">➕ Add First Product</button>
        </div>
      <?php else: ?>
        <div class="dash-card">
          <div class="dash-card__header">
            <h3>Recent Products</h3>
            <button class="btn btn--outline-dark btn--sm" onclick="showTab('products', document.querySelector('[onclick*=products]'))">View All</button>
          </div>
          <table class="dash-table">
            <thead>
              <tr>
                <th>Product</th>
                <th>Price</th>
                <th>Status</th>
                <th>Views</th>
                <th>Eco</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach (array_slice($myProducts, 0, 5) as $p): ?>
                <tr>
                  <td>
                    <a href="<?= url('pages/product.php?id=' . $p['id']) ?>" style="color:var(--primary); font-weight:500;">
                      <?= e(mb_strimwidth($p['name'], 0, 40, '...')) ?>
                    </a>
                  </td>
                  <td><?= formatPrice((float)$p['price'], $p['currency']) ?></td>
                  <td><span class="status-pill status-pill--<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
                  <td><?= number_format($p['view_count']) ?></td>
                  <td>
                    <?php if ($p['eco_score'] > 0): ?>
                      <span style="color:var(--accent); font-weight:600;">🌿 <?= $p['eco_score'] ?></span>
                    <?php else: ?>
                      <span style="color:var(--text-muted);">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div id="tab-products" class="dash-tab">
      <div class="dash-header">
        <div>
          <h1 class="dash-title">My Products</h1>
          <p class="dash-sub"><?= count($myProducts) ?> product<?= count($myProducts) != 1 ? 's' : '' ?> listed</p>
        </div>
        <button class="btn btn--primary" onclick="showTab('add-product', document.querySelector('[onclick*=add-product]'))">➕ Add Product</button>
      </div>

      <?php if (empty($myProducts)): ?>
        <div class="empty-state">
          <div style="font-size:3rem;">📦</div>
          <h3>No products yet</h3>
        </div>
      <?php else: ?>
        <div class="product-list">
          <?php foreach ($myProducts as $p): ?>
            <div class="product-row">
              <div class="product-row__img"><img src="<?= e(getProductImage($p)) ?>"></div>
              <div class="product-row__info">
                <a href="<?= url('pages/product.php?id=' . $p['id']) ?>" class="product-row__name"><?= e($p['name']) ?></a>
                <div class="product-row__meta">
                  <span><?= e($p['cat_name'] ?? '—') ?></span>
                  <?php if ($_isAdmin && !empty($p['seller_name'])): ?><span style="color:#1565C0; font-size:.72rem;">🏪 <?= e($p['seller_name']) ?></span><?php endif; ?>
                  <?php if ($p['is_local']): ?><span class="badge-local" style="background:#FFF8E1; color:#F57F17; padding:.1rem .4rem; border-radius:4px; font-weight:600;">📍 Local</span><?php endif; ?>
                  <?php if ($p['eco_score'] >= 60): ?><span class="badge-eco" style="background:#E8F5E9; color:#2E7D32; padding:.1rem .4rem; border-radius:4px; font-weight:600;">🌿 <?= $p['eco_score'] ?></span><?php endif; ?>
                </div>
              </div>
              <div class="product-row__price"><?= formatPrice((float)$p['price'], $p['currency']) ?></div>
              <div><span class="status-pill status-pill--<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></div>
              <div style="text-align:center; color:var(--text-muted); font-size:.875rem;">👁️ <?= number_format($p['view_count']) ?></div>
              <div class="product-row__actions">
                <a href="<?= url('pages/product.php?id=' . $p['id']) ?>" class="btn btn--outline-dark btn--sm">View</a>
                <button type="button" class="btn btn--outline-dark btn--sm" onclick="loadEditProduct(<?= $p['id'] ?>)">Edit</button>
                <a href="<?= url('pages/product-proof.php?id=' . $p['id']) ?>" class="btn btn--sm <?= $p['proof_status'] === 'verified' ? 'btn--primary' : 'btn--outline-dark' ?>" style="<?= $p['proof_status'] === 'verified' ? 'background:#2E7D32;border-color:#2E7D32;' : '' ?>">📄 Proof</a>
                <button type="button" class="btn btn--danger btn--sm" onclick="deleteProduct(<?= $p['id'] ?>, '<?= e(addslashes($p['name'])) ?>')">Del</button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div id="tab-add-product" class="dash-tab">
      <div class="dash-header">
        <div>
          <h1 class="dash-title" id="formTitle">➕ Add New Product</h1>
        </div>
      </div>
      <form id="productForm" class="product-form" enctype="multipart/form-data" onsubmit="return false;">
        <input type="hidden" name="action" value="save_product">
        <input type="hidden" name="product_id" id="editProductId" value="">
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

        <div class="form-grid">
          <div>
            <div class="dash-card" style="padding:1.5rem; margin-bottom:1.25rem;">
              <h3 class="form-section-title">Basic Info</h3>
              <div class="form-group"><label class="form-label">Product Name *</label><input type="text" name="name" id="f_name" class="form-input" required></div>
              <div class="form-group">
                <label class="form-label">Category *</label>
                <select name="category_id" id="f_category" class="form-select" required>
                  <option value="">— Select —</option>
                  <?php foreach ($categories as $cat): ?><option value="<?= $cat['id'] ?>"><?= e($cat['icon'] ?? '') ?> <?= e($cat['name']) ?></option><?php endforeach; ?>
                </select>
              </div>
              <div class="form-group"><label class="form-label">Description</label><textarea name="description" id="f_description" class="form-textarea" rows="5"></textarea></div>
            </div>

            <div class="dash-card" style="padding:1.5rem; margin-bottom:1.25rem;">
              <h3 class="form-section-title">Pricing & Stock</h3>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
                <div class="form-group"><label class="form-label">Price (KES) *</label><input type="number" name="price" id="f_price" class="form-input" step="0.01" min="0" required></div>
                <div class="form-group"><label class="form-label">Original Price</label><input type="number" name="original_price" id="f_original_price" class="form-input" step="0.01" min="0"></div>
              </div>
              <div class="form-group"><label class="form-label">Stock Quantity *</label><input type="number" name="stock_qty" id="f_stock_qty" class="form-input" min="0" required></div>
            </div>

            <div class="dash-card" style="padding:1.5rem;">
              <h3 class="form-section-title">Images</h3>
              <div id="existingImagesWrap" style="display:none; margin-bottom:1rem;">
                <div id="existingImagesGrid" style="display:flex; gap:.5rem; flex-wrap:wrap;"></div>
                <input type="hidden" name="keep_images" id="keepImagesInput" value="">
              </div>
              <div class="upload-zone" onclick="document.getElementById('f_images').click()">📸 Upload new images</div>
              <input type="file" name="images[]" id="f_images" multiple accept="image/*" style="display:none" onchange="previewNewImages(this)">
              <div id="imagePreviewGrid" style="display:flex; gap:.5rem; flex-wrap:wrap; margin-top:.75rem;"></div>
            </div>
          </div>

          <div>
            <div class="dash-card" style="padding:1.5rem; margin-bottom:1.25rem;">
              <h3 class="form-section-title">🌿 Sustainability Info</h3>

              <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin-bottom:1rem;">
                <div class="form-group">
                  <label class="form-label">Weight (kg) *</label>
                  <input type="number" id="f_weight" class="form-input" step="0.1" min="0" value="1.0" oninput="calculateLiveEcoMetrics()">
                </div>
                <div class="form-group">
                  <label class="form-label">Shipping Distance (km)</label>
                  <input type="number" id="f_distance" class="form-input" step="1" min="0" value="50" oninput="calculateLiveEcoMetrics()">
                </div>
              </div>

              <div class="form-group" style="margin-bottom:1.5rem;">
                <label class="form-label">Primary Material *</label>
                <select id="f_material" class="form-select" style="width: 100%;" onchange="calculateLiveEcoMetrics()">
                  <option value="default">Mixed / Other</option>
                  <option value="cotton">Cotton / Textile</option>
                  <option value="plastic">Plastic / Synthetic</option>
                  <option value="wood">Wood / Paper</option>
                  <option value="metal">Metal</option>
                  <option value="recycled">100% Recycled Material</option>
                </select>
              </div>

              <div style="display:flex; flex-direction:column; gap:.75rem; margin-bottom:1.5rem;">
                <label class="toggle-label"><input type="checkbox" name="ethical_sourcing" id="f_ethical" value="1" class="toggle-input" onchange="calculateLiveEcoMetrics()"><span class="toggle-track"></span><span>✅ Ethically sourced</span></label>
                <label class="toggle-label"><input type="checkbox" name="is_local" id="f_local" value="1" class="toggle-input" onchange="calculateLiveEcoMetrics()"><span class="toggle-track"></span><span>📍 Locally made</span></label>
              </div>

              <div style="background:#F1F8E9; border:1px solid #C5E1A5; padding:1.25rem; border-radius:var(--radius);">
                <p style="font-size:0.85rem; color:#2E7D32; font-weight:700; margin:0 0 0.5rem 0; display:flex; justify-content:space-between; align-items:center;">
                  <span>🤖 AI Calculated Eco Score</span>
                  <strong id="ecoScoreDisplay" style="font-size:1.4rem;">100</strong>
                </p>
                <input type="hidden" name="eco_score" id="f_eco_score" value="100">

                <div id="ecoScoreBar" style="height:8px; background:rgba(0,0,0,0.1); border-radius:99px; overflow:hidden; margin-bottom:1rem;">
                  <div id="ecoScoreFill" style="width:100%; height:100%; background:#2E7D32; transition:.3s;"></div>
                </div>

                <div class="form-group" style="margin:0;">
                  <label class="form-label" style="color:#2E7D32;">Calculated Carbon Footprint (kg CO₂)</label>
                  <input type="number" name="carbon_footprint" id="f_carbon" class="form-input" step="0.1" readonly style="background:#fff; border-color:#C5E1A5; color:#1B5E20; font-weight:700;">
                </div>
              </div>
            </div>

            <div class="dash-card" style="padding:1.5rem; margin-bottom:1.25rem;">
              <h3 class="form-section-title">📍 Origin Location</h3>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
                <div class="form-group">
                  <label class="form-label">City / Town *</label>
                  <select name="origin_city" id="f_city" class="form-select" required>
                    <option value="">— Select Town —</option>
                    <?php
                    $kenyanTowns = ['Nairobi', 'Mombasa', 'Nakuru', 'Kisumu', 'Eldoret', 'Thika', 'Kakamega', 'Nyeri', 'Machakos', 'Malindi', 'Naivasha', 'Kitale', 'Garissa', 'Meru', 'Embu', 'Nanyuki', 'Kiambu'];
                    sort($kenyanTowns);
                    foreach ($kenyanTowns as $town): ?>
                      <option value="<?= $town ?>"><?= $town ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="form-group">
                  <label class="form-label">Country Code</label>
                  <input type="text" name="origin_country" id="f_country" class="form-input" maxlength="2" value="KE" readonly style="background:#f8fafc; color:#64748b; cursor:not-allowed;">
                </div>
              </div>
            </div>

            <div class="dash-card" style="padding:1.5rem;">
              <h3 class="form-section-title">Listing Status</h3>
              <label><input type="radio" name="status" value="active" checked> ✅ Active</label><br><br>
              <label><input type="radio" name="status" value="inactive"> 📝 Draft</label>
            </div>
          </div>
        </div>

        <div style="display:flex; gap:1rem; justify-content:flex-end; padding-top:1rem;">
          <button type="button" class="btn btn--outline-dark" id="cancelEdit" onclick="resetProductForm()" style="display:none;">Cancel Edit</button>
          <button type="button" class="btn btn--primary btn--lg" id="submitBtn" onclick="submitProductForm()">➕ Publish Product</button>
        </div>
        <div id="formMessage" style="display:none; margin-top:.75rem;"></div>
      </form>
    </div>

    <div id="tab-orders" class="dash-tab">
      <div class="dash-header">
        <div>
          <h1 class="dash-title">Orders</h1>
        </div>
      </div>
      <?php
      $ordersQuery = $db->prepare("
          SELECT o.id, o.status, o.created_at, o.total, o.payment_method, u.name AS buyer_name,
                 GROUP_CONCAT(p.name SEPARATOR ', ') AS product_names
          FROM orders o
          JOIN order_items oi ON oi.order_id = o.id
          JOIN products p ON oi.product_id = p.id
          JOIN users u ON o.user_id = u.id
          WHERE p.seller_id = ? GROUP BY o.id ORDER BY o.created_at DESC LIMIT 50
      ");
      $ordersQuery->execute([$userId]);
      $myOrders = $ordersQuery->fetchAll();
      ?>
      <?php if (empty($myOrders)): ?>
        <div class="empty-state">
          <h3>No orders yet</h3>
        </div>
      <?php else: ?>
        <div class="dash-card">
          <table class="dash-table">
            <thead>
              <tr>
                <th>Order #</th>
                <th>Buyer</th>
                <th>Products</th>
                <th>Amount</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($myOrders as $ord): ?>
                <tr>
                  <td>#<?= $ord['id'] ?></td>
                  <td><?= e($ord['buyer_name']) ?></td>
                  <td><?= e(mb_strimwidth($ord['product_names'], 0, 60, '...')) ?></td>
                  <td><?= formatPrice((float)$ord['total']) ?></td>
                  <td><span class="status-pill status-pill--<?= $ord['status'] ?>"><?= ucfirst($ord['status']) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div id="tab-returns" class="dash-tab">
      <div class="dash-header">
        <div>
          <h1 class="dash-title">Return Requests</h1>
          <p class="dash-sub">Manage items buyers want to send back.</p>
        </div>
      </div>
      <?php
      $returnsQuery = $db->prepare("
          SELECT r.*, o.total, u.name AS buyer_name,
                 GROUP_CONCAT(p.name SEPARATOR ', ') AS product_names
          FROM return_requests r
          JOIN orders o ON r.order_id = o.id
          JOIN order_items oi ON o.id = oi.order_id
          JOIN products p ON oi.product_id = p.id
          JOIN users u ON r.user_id = u.id
          WHERE p.seller_id = ?
          GROUP BY r.id
          ORDER BY r.created_at DESC
      ");
      $returnsQuery->execute([$userId]);
      $myReturns = $returnsQuery->fetchAll();
      ?>

      <?php if (empty($myReturns)): ?>
        <div class="empty-state">
          <div style="font-size:3rem;">📦</div>
          <h3>No return requests</h3>
          <p>Your buyers are happy with their products!</p>
        </div>
      <?php else: ?>
        <div class="dash-card">
          <table class="dash-table">
            <thead>
              <tr>
                <th>Order #</th>
                <th>Buyer</th>
                <th>Reason</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($myReturns as $ret): ?>
                <tr>
                  <td><strong style="color:var(--primary);">#<?= $ret['order_id'] ?></strong></td>
                  <td><?= e($ret['buyer_name']) ?></td>
                  <td><?= e($ret['reason']) ?></td>
                  <td>
                    <span class="status-pill status-pill--<?= $ret['status'] ?>"><?= ucfirst($ret['status']) ?></span>
                  </td>
                  <td>
                    <?php if ($ret['status'] === 'pending'): ?>
                      <div style="display:flex; gap:.5rem;">
                        <form method="POST" action="">
                          <?= csrfField() ?>
                          <input type="hidden" name="action" value="approve_return">
                          <input type="hidden" name="return_id" value="<?= $ret['id'] ?>">
                          <button type="submit" class="btn btn--sm" style="background:#E8F5E9; color:#2E7D32; border:1px solid #A5D6A7; font-weight:bold; cursor:pointer;" onclick="return confirm('Approve this return?')">Approve</button>
                        </form>
                        <form method="POST" action="">
                          <?= csrfField() ?>
                          <input type="hidden" name="action" value="reject_return">
                          <input type="hidden" name="return_id" value="<?= $ret['id'] ?>">
                          <button type="submit" class="btn btn--sm" style="background:#FFEBEE; color:#C62828; border:1px solid #FFCDD2; font-weight:bold; cursor:pointer;" onclick="return confirm('Reject this return?')">Reject</button>
                        </form>
                      </div>
                    <?php else: ?>
                      <span style="color:var(--text-muted); font-size:.8rem; font-weight:bold;">Resolved</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

  </div>
</div>

<script>
  function showTab(name, clickedLink) {
    document.querySelectorAll('.dash-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.dash-nav__link').forEach(l => l.classList.remove('active'));
    document.getElementById('tab-' + name).classList.add('active');
    if (clickedLink) clickedLink.classList.add('active');
    window.scrollTo(0, 0);
    return false;
  }

  document.addEventListener('DOMContentLoaded', () => {
    const hash = window.location.hash.replace('#', '');
    if (['overview', 'products', 'add-product', 'orders', 'returns'].includes(hash)) {
      showTab(hash, document.querySelector(`[onclick*="${hash}"]`));
    }
    calculateLiveEcoMetrics();
  });

  // (Keeping all original JavaScript untouched below...)
  function calculateLiveEcoMetrics() {
    const weightKg = parseFloat(document.getElementById('f_weight').value) || 0;
    const material = document.getElementById('f_material').value || 'default';
    const distanceKm = parseFloat(document.getElementById('f_distance').value) || 0;
    const isLocal = document.getElementById('f_local').checked;
    const isEthical = document.getElementById('f_ethical').checked;

    const materialFactors = {
      'cotton': 2.1,
      'plastic': 6.0,
      'wood': 0.5,
      'metal': 4.5,
      'recycled': 1.2,
      'default': 3.0
    };
    const matFactor = materialFactors[material] || materialFactors['default'];

    const transportEmissions = (weightKg / 1000) * distanceKm * 0.1;
    const manufacturingEmissions = weightKg * matFactor;
    let carbonFootprint = Math.round((manufacturingEmissions + transportEmissions) * 100) / 100;

    let ecoScore = 100 - (carbonFootprint * 1.5);
    if (isLocal) ecoScore += 15;
    if (isEthical) ecoScore += 20;

    ecoScore = Math.min(100, ecoScore);
    if (material === 'plastic') ecoScore -= 25;
    if (material === 'metal') ecoScore -= 15;
    ecoScore = Math.max(0, Math.round(ecoScore));

    document.getElementById('f_carbon').value = carbonFootprint;
    document.getElementById('f_eco_score').value = ecoScore;
    updateEcoDisplay(ecoScore);
  }

  function updateEcoDisplay(val) {
    document.getElementById('ecoScoreDisplay').textContent = val;
    document.getElementById('ecoScoreFill').style.width = val + '%';
    document.getElementById('ecoScoreFill').style.background = val >= 80 ? '#2E7D32' : val >= 60 ? '#558B2F' : val >= 40 ? '#F57F17' : '#9E9E9E';
  }

  let _keepImages = [];

  function previewNewImages(input) {
    const grid = document.getElementById('imagePreviewGrid');
    grid.innerHTML = '';
    Array.from(input.files).slice(0, 6).forEach((file, idx) => {
      const reader = new FileReader();
      reader.onload = e => {
        const div = document.createElement('div');
        div.style.cssText = 'position:relative;width:70px;height:70px;border-radius:8px;overflow:hidden;border:1.5px solid var(--border);flex-shrink:0;';
        div.innerHTML = `<img src="${e.target.result}" style="width:100%;height:100%;object-fit:cover;">
          <button type="button" onclick="removeNewImage(this, ${idx})" style="position:absolute;top:2px;right:2px;width:18px;height:18px;border-radius:99px;background:rgba(0,0,0,.65);color:#fff;border:none;cursor:pointer;font-size:.65rem;line-height:1;display:flex;align-items:center;justify-content:center;">✕</button>`;
        grid.appendChild(div);
      };
      reader.readAsDataURL(file);
    });
  }

  function removeNewImage(btn, idx) {
    const input = document.getElementById('f_images');
    const dt = new DataTransfer();
    Array.from(input.files).forEach((f, i) => {
      if (i !== idx) dt.items.add(f);
    });
    input.files = dt.files;
    previewNewImages(input);
  }

  function loadExistingImages(images) {
    _keepImages = [...images];
    const wrap = document.getElementById('existingImagesWrap');
    const grid = document.getElementById('existingImagesGrid');
    if (!images.length) {
      wrap.style.display = 'none';
      return;
    }
    wrap.style.display = 'block';
    grid.innerHTML = '';
    images.forEach(filename => {
      const div = document.createElement('div');
      div.style.cssText = 'position:relative;width:70px;height:70px;border-radius:8px;overflow:hidden;border:1.5px solid var(--border);flex-shrink:0;';
      div.dataset.filename = filename;
      div.innerHTML = `<img src="<?= url('assets/images/uploads/') ?>${filename}" style="width:100%;height:100%;object-fit:cover;" onerror="this.parentNode.style.background='#e8f5e9'">
        <button type="button" onclick="removeExistingImage(this, '${filename}')" style="position:absolute;top:2px;right:2px;width:18px;height:18px;border-radius:99px;background:rgba(198,40,40,.85);color:#fff;border:none;cursor:pointer;font-size:.65rem;line-height:1;display:flex;align-items:center;justify-content:center;">✕</button>`;
      grid.appendChild(div);
    });
    document.getElementById('keepImagesInput').value = JSON.stringify(_keepImages);
  }

  function removeExistingImage(btn, filename) {
    _keepImages = _keepImages.filter(f => f !== filename);
    const div = btn.closest('div[data-filename]');
    div.style.opacity = '0.3';
    div.style.pointerEvents = 'none';
    const strike = document.createElement('div');
    strike.style.cssText = 'position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:1.5rem;';
    strike.textContent = '🗑️';
    div.appendChild(strike);
    document.getElementById('keepImagesInput').value = JSON.stringify(_keepImages);
  }

  async function submitProductForm() {
    const form = document.getElementById('productForm');
    const btn = document.getElementById('submitBtn');
    const msg = document.getElementById('formMessage');

    btn.disabled = true;
    btn.textContent = '⏳ Saving…';
    msg.style.display = 'none';

    try {
      const base = document.querySelector('meta[name="app-url"]')?.content || window.location.origin + '/ecomart';
      const res = await fetch(base + '/api/product-save.php', {
        method: 'POST',
        body: new FormData(form)
      });
      const data = await res.json();

      msg.style.display = 'block';
      if (data.success) {
        msg.className = 'flash flash--success';
        msg.innerHTML = `✅ ${data.message} — <a href="${base}/pages/product.php?id=${data.product_id}" style="color:inherit;text-decoration:underline;">View product →</a>`;
        resetProductForm();
        setTimeout(() => window.location.reload(), 1500);
      } else {
        msg.className = 'flash flash--error';
        msg.textContent = '❌ ' + (data.message || 'Something went wrong.');
      }
    } catch (err) {
      msg.style.display = 'block';
      msg.className = 'flash flash--error';
      msg.textContent = '❌ Network error.';
    } finally {
      btn.disabled = false;
      btn.textContent = document.getElementById('editProductId').value ? '💾 Update Product' : '➕ Publish Product';
    }
  }

  async function loadEditProduct(id) {
    try {
      const res = await fetch(`<?= url('api/product-save.php') ?>?action=get&id=${id}`);
      const data = await res.json();
      if (!data.success) {
        alert('Could not load product details.');
        return;
      }

      const p = data.product;
      document.getElementById('editProductId').value = p.id;
      document.getElementById('f_name').value = p.name;
      document.getElementById('f_category').value = p.category_id;
      document.getElementById('f_description').value = p.description || '';
      document.getElementById('f_price').value = p.price;
      document.getElementById('f_original_price').value = p.original_price || '';
      document.getElementById('f_stock_qty').value = p.stock_qty;
      document.getElementById('f_eco_score').value = p.eco_score;
      document.getElementById('f_carbon').value = p.carbon_footprint || '';
      updateEcoDisplay(p.eco_score);
      document.getElementById('f_ethical').checked = p.ethical_sourcing == 1;
      document.getElementById('f_local').checked = p.is_local == 1;
      document.getElementById('f_city').value = p.origin_city || '';
      document.getElementById('f_country').value = p.origin_country || 'KE';
      document.querySelector(`input[name="status"][value="${p.status}"]`).checked = true;

      const imgs = Array.isArray(p.images) ? p.images : (JSON.parse(p.images_json || '[]'));
      loadExistingImages(imgs);
      document.getElementById('imagePreviewGrid').innerHTML = '';
      document.getElementById('f_images').value = '';

      document.getElementById('submitBtn').textContent = '💾 Update Product';
      document.getElementById('formTitle').textContent = '✏️ Edit Product';
      document.getElementById('cancelEdit').style.display = 'inline-flex';

      showTab('add-product', document.querySelector('[onclick*="add-product"]'));
    } catch (e) {
      alert('Network error loading product.');
    }
  }

  function resetProductForm() {
    document.getElementById('productForm').reset();
    document.getElementById('editProductId').value = '';
    document.getElementById('submitBtn').textContent = '➕ Publish Product';
    document.getElementById('formTitle').textContent = '➕ Add New Product';
    document.getElementById('cancelEdit').style.display = 'none';
    document.getElementById('imagePreviewGrid').innerHTML = '';
    document.getElementById('existingImagesGrid').innerHTML = '';
    document.getElementById('existingImagesWrap').style.display = 'none';
    document.getElementById('keepImagesInput').value = '';
    _keepImages = [];
    document.getElementById('formMessage').style.display = 'none';
    calculateLiveEcoMetrics();
  }

  async function deleteProduct(id, name) {
    if (!confirm(`Are you sure you want to delete "${name}"? This cannot be undone.`)) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('product_id', id);
    fd.append('csrf_token', '<?= csrfToken() ?>');

    try {
      const res = await fetch('<?= url('api/product-save.php') ?>', {
        method: 'POST',
        body: fd
      });
      const data = await res.json();
      if (data.success) {
        alert('✅ Product deleted successfully!');
        setTimeout(() => location.reload(), 500);
      } else {
        alert('❌ ' + (data.message || 'Could not delete product.'));
      }
    } catch (e) {
      alert('❌ Network error while deleting product.');
    }
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>