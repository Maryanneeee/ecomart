<?php
// pages/category.php — Category product listing
error_reporting(0);
require_once __DIR__ . '/../includes/bootstrap.php';

$db   = getDB();
$slug = trim($_GET['slug'] ?? '');

// Fetch category
$stmt = $db->prepare("SELECT * FROM categories WHERE slug = ?");
$stmt->execute([$slug]);
$category = $stmt->fetch();

if (!$category) {
  header('Location: ' . url('pages/search.php'));
  exit;
}

// Filters
$sort     = $_GET['sort']      ?? 'newest';
$minEco   = (int)($_GET['eco']       ?? 0);
$maxPrice = (int)($_GET['max_price'] ?? 0);
$ethical  = isset($_GET['ethical'])  ? 1 : null;
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 20;
$offset   = ($page - 1) * $perPage;

// Build query
$where  = ["p.category_id = ?", "p.status = 'active'"];
$params = [$category['id']];

if ($minEco > 0) {
  $where[] = "p.eco_score >= ?";
  $params[] = $minEco;
}
if ($maxPrice > 0) {
  $where[] = "p.price <= ?";
  $params[] = $maxPrice;
}
if ($ethical !== null) {
  $where[] = "p.ethical_sourcing = ?";
  $params[] = $ethical;
}

$orderBy = match ($sort) {
  'price_asc'  => 'p.price ASC',
  'price_desc' => 'p.price DESC',
  'eco'        => 'p.eco_score DESC',
  'popular'    => 'p.view_count DESC',
  default      => 'p.created_at DESC',
};

$whereSQL = implode(' AND ', $where);

$countStmt = $db->prepare("SELECT COUNT(*) FROM products p WHERE $whereSQL");
$countStmt->execute($params);
$totalProducts = (int)$countStmt->fetchColumn();
$totalPages    = max(1, ceil($totalProducts / $perPage));

$stmt = $db->prepare("
    SELECT 
           p.id, p.seller_id, p.category_id, p.name, p.slug, p.description,
           p.price, p.original_price, p.currency, p.stock_qty, p.images_json,
           p.eco_score, p.carbon_footprint, p.is_local, p.ethical_sourcing,
           p.origin_city, p.origin_country, p.blockchain_cert, p.status,
           p.view_count, p.created_at,
           u.name AS seller_name, u.is_verified_seller, u.region AS seller_region
    FROM products p
    JOIN users u ON p.seller_id = u.id
    WHERE $whereSQL
    ORDER BY $orderBy
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$products = $stmt->fetchAll();

$pageTitle = $category['name'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="padding-top:1.5rem; padding-bottom:4rem;">

  <nav style="font-size:.82rem; color:var(--text-muted); margin-bottom:1rem;">
    <a href="<?= url() ?>" style="color:var(--text-muted); text-decoration:none;">Home</a>
    <span style="margin:0 .4rem;">›</span>
    <span><?= e($category['name']) ?></span>
  </nav>

  <div style="display:flex; align-items:center; gap:1rem; margin-bottom:1.5rem;">
    <div style="font-size:2.5rem;"><?= e($category['icon'] ?? '🛍️') ?></div>
    <div>
      <h1 style="font-size:1.6rem; margin:0;"><?= e($category['name']) ?></h1>
      <p style="color:var(--text-muted); margin:.25rem 0 0; font-size:.88rem;">
        <?= $totalProducts ?> product<?= $totalProducts !== 1 ? 's' : '' ?>
      </p>
    </div>
  </div>

  <div style="display:grid; grid-template-columns:220px 1fr; gap:1.5rem; align-items:start;">

    <aside>
      <div class="checkout-card" style="padding:1.25rem;">
        <h3 style="font-size:.95rem; font-weight:700; margin-bottom:1rem;">🔧 Filters</h3>

        <form method="GET" action="">
          <input type="hidden" name="slug" value="<?= e($slug) ?>">

          <div style="margin-bottom:1rem;">
            <label class="form-label">Sort By</label>
            <select name="sort" class="form-input" style="font-size:.85rem;" onchange="this.form.submit()">
              <option value="newest" <?= $sort === 'newest'     ? 'selected' : '' ?>>Newest</option>
              <option value="popular" <?= $sort === 'popular'    ? 'selected' : '' ?>>Most Popular</option>
              <option value="price_asc" <?= $sort === 'price_asc'  ? 'selected' : '' ?>>Price: Low→High</option>
              <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High→Low</option>
              <option value="eco" <?= $sort === 'eco'        ? 'selected' : '' ?>>Eco Score</option>
            </select>
          </div>

          <div style="margin-bottom:1rem;">
            <label class="form-label">Max Price (KSh)</label>
            <input type="number" name="max_price" class="form-input"
              value="<?= $maxPrice ?: '' ?>" placeholder="e.g. 5000" style="font-size:.85rem;">
          </div>

          <div style="margin-bottom:1rem;">
            <label class="form-label">Min Eco Score: <strong id="ecoVal"><?= $minEco ?: 0 ?></strong></label>
            <input type="range" name="eco" min="0" max="100" value="<?= $minEco ?>"
              style="width:100%; accent-color:var(--primary);" oninput="document.getElementById('ecoVal').textContent=this.value">
          </div>

          <div style="display:flex; flex-direction:column; gap:.5rem; margin-bottom:1.25rem;">
            <label style="display:flex; align-items:center; gap:.5rem; font-size:.85rem; cursor:pointer;">
              <input type="checkbox" name="ethical" <?= $ethical ? 'checked' : '' ?>> ✅ Ethically Sourced
            </label>
          </div>

          <button type="submit" class="btn btn--primary btn--full" style="font-size:.85rem;">Apply Filters</button>
          <a href="?slug=<?= e($slug) ?>" style="display:block; text-align:center; font-size:.8rem; color:var(--text-muted); margin-top:.5rem;">Clear filters</a>
        </form>
      </div>
    </aside>

    <div>
      <?php if (empty($products)): ?>
        <div style="text-align:center; padding:4rem 2rem; color:var(--text-muted);">
          <div style="font-size:3rem; margin-bottom:1rem;">🔍</div>
          <h3>No products found</h3>
          <p>Try adjusting your filters or <a href="?slug=<?= e($slug) ?>">clear them</a>.</p>
        </div>
      <?php else: ?>
        <div class="products-grid">
          <?php foreach ($products as $p): ?>
            <?php include __DIR__ . '/../includes/product-card.php'; ?>
          <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
          <div style="display:flex; justify-content:center; gap:.5rem; margin-top:2rem; flex-wrap:wrap;">
            <?php for ($i = 1; $i <= $totalPages; $i++):
              $active = $i === $page;
              $params_url = http_build_query(array_merge($_GET, ['page' => $i]));
            ?>
              <a href="?<?= $params_url ?>"
                style="padding:.45rem .85rem; border-radius:var(--radius); font-size:.85rem; font-weight:500;
                        background:<?= $active ? 'var(--primary)' : 'var(--bg)' ?>;
                        color:<?= $active ? '#fff' : 'var(--text)' ?>;
                        border:1px solid <?= $active ? 'var(--primary)' : 'var(--border)' ?>;
                        text-decoration:none;">
                <?= $i ?>
              </a>
            <?php endfor; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>

  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>