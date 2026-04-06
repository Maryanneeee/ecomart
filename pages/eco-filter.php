<?php
// pages/eco-filter.php — Filter products by sustainability metrics
error_reporting(0);
require_once __DIR__ . '/../includes/bootstrap.php';

$db = getDB();

// Filters
$minEco    = (int)($_GET['eco']       ?? 70);
$local     = isset($_GET['local'])    ? 1 : null;
$ethical   = isset($_GET['ethical'])  ? 1 : null;
$maxCarbon = (float)($_GET['carbon']  ?? 0);
$catId     = (int)($_GET['cat']       ?? 0);
$sort      = $_GET['sort']            ?? 'eco';
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 20;
$offset    = ($page - 1) * $perPage;

$where  = ["p.status = 'active'", "p.eco_score >= ?"];
$params = [$minEco];

if ($local !== null) {
  $where[] = "p.is_local = ?";
  $params[] = 1;
}
if ($ethical !== null) {
  $where[] = "p.ethical_sourcing = ?";
  $params[] = 1;
}
if ($maxCarbon > 0) {
  $where[] = "p.carbon_footprint <= ?";
  $params[] = $maxCarbon;
}
if ($catId > 0) {
  $where[] = "p.category_id = ?";
  $params[] = $catId;
}

$orderBy = match ($sort) {
  'price_asc'  => 'p.price ASC',
  'price_desc' => 'p.price DESC',
  'carbon'     => 'p.carbon_footprint ASC',
  'newest'     => 'p.created_at DESC',
  default      => 'p.eco_score DESC',
};

$whereSQL   = implode(' AND ', $where);
$countStmt  = $db->prepare("SELECT COUNT(*) FROM products p WHERE $whereSQL");
$countStmt->execute($params);
$total      = (int)$countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $perPage));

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

// Categories for filter
$categories = $db->query("SELECT id, name, icon FROM categories WHERE parent_id IS NULL ORDER BY sort_order")->fetchAll();

$pageTitle = 'Eco Filter';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="padding-top:1.5rem; padding-bottom:4rem;">

  <!-- Hero banner -->
  <div style="background:linear-gradient(135deg,#1B5E20,#2E7D32,#388E3C); border-radius:var(--radius-lg); padding:2rem; margin-bottom:2rem; color:#fff; display:flex; align-items:center; gap:1.5rem;">
    <div style="font-size:3.5rem;">🌍</div>
    <div>
      <h1 style="margin:0; font-size:1.6rem;">Eco Filter</h1>
      <p style="margin:.4rem 0 0; opacity:.9; font-size:.9rem;">
        Browse products by sustainability — eco score, carbon footprint, local sourcing and ethical production.
      </p>
    </div>
    <div style="margin-left:auto; text-align:right; background:rgba(255,255,255,.15); padding:.75rem 1.25rem; border-radius:var(--radius);">
      <strong style="font-size:1.4rem;"><?= $total ?></strong>
      <span style="display:block; font-size:.78rem; opacity:.85;">eco products</span>
    </div>
  </div>

  <div style="display:grid; grid-template-columns:230px 1fr; gap:1.5rem; align-items:start;">

    <!-- ── FILTERS ── -->
    <aside>
      <div class="checkout-card" style="padding:1.25rem;">
        <h3 style="font-size:.95rem; font-weight:700; margin-bottom:1rem;">🌿 Eco Filters</h3>

        <form method="GET" action="">

          <!-- Min eco score -->
          <div style="margin-bottom:1.25rem;">
            <label class="form-label">
              Min Eco Score: <strong id="ecoVal" style="color:#2E7D32;"><?= $minEco ?></strong>/100
            </label>
            <input type="range" name="eco" min="0" max="100" value="<?= $minEco ?>"
              style="width:100%; accent-color:#2E7D32;"
              oninput="document.getElementById('ecoVal').textContent=this.value">
            <div style="display:flex; justify-content:space-between; font-size:.7rem; color:var(--text-muted);">
              <span>0</span><span>50</span><span>100</span>
            </div>
          </div>

          <!-- Max carbon -->
          <div style="margin-bottom:1.25rem;">
            <label class="form-label">Max Carbon Footprint (kg CO₂)</label>
            <input type="number" name="carbon" class="form-input" step="0.1"
              value="<?= $maxCarbon ?: '' ?>" placeholder="e.g. 2.0" style="font-size:.85rem;">
          </div>

          <!-- Category -->
          <div style="margin-bottom:1.25rem;">
            <label class="form-label">Category</label>
            <select name="cat" class="form-input" style="font-size:.85rem;">
              <option value="0">All Categories</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>>
                  <?= e($c['icon'] ?? '') ?> <?= e($c['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Sort -->
          <div style="margin-bottom:1.25rem;">
            <label class="form-label">Sort By</label>
            <select name="sort" class="form-input" style="font-size:.85rem;">
              <option value="eco" <?= $sort === 'eco'        ? 'selected' : '' ?>>Eco Score (High→Low)</option>
              <option value="carbon" <?= $sort === 'carbon'     ? 'selected' : '' ?>>Carbon Footprint (Low→High)</option>
              <option value="newest" <?= $sort === 'newest'     ? 'selected' : '' ?>>Newest</option>
              <option value="price_asc" <?= $sort === 'price_asc'  ? 'selected' : '' ?>>Price: Low→High</option>
              <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High→Low</option>
            </select>
          </div>

          <!-- Checkboxes -->
          <div style="display:flex; flex-direction:column; gap:.6rem; margin-bottom:1.25rem;">
            <label style="display:flex; align-items:center; gap:.5rem; font-size:.85rem; cursor:pointer;">
              <input type="checkbox" name="local" <?= $local ? 'checked' : '' ?> style="accent-color:#2E7D32;">
              🇰🇪 Kenya Made Only
            </label>
            <label style="display:flex; align-items:center; gap:.5rem; font-size:.85rem; cursor:pointer;">
              <input type="checkbox" name="ethical" <?= $ethical ? 'checked' : '' ?> style="accent-color:#2E7D32;">
              ✅ Ethically Sourced
            </label>
          </div>

          <button type="submit" class="btn btn--primary btn--full" style="background:#2E7D32; border-color:#2E7D32; font-size:.85rem;">
            🌍 Apply Eco Filters
          </button>
          <a href="eco-filter.php" style="display:block; text-align:center; font-size:.8rem; color:var(--text-muted); margin-top:.5rem;">
            Reset filters
          </a>
        </form>
      </div>

      <!-- Eco score legend -->
      <div class="checkout-card" style="padding:1.25rem; margin-top:1rem;">
        <h3 style="font-size:.85rem; font-weight:700; margin-bottom:.75rem;">🏅 Eco Score Guide</h3>
        <?php foreach (
          [
            ['90-100', '#1B5E20', '⭐ Exceptional'],
            ['75-89',  '#2E7D32', '✅ Great'],
            ['60-74',  '#388E3C', '👍 Good'],
            ['40-59',  '#F9A825', '⚠️ Fair'],
            ['0-39',   '#C62828', '❌ Poor'],
          ] as [$range, $color, $label]
        ): ?>
          <div style="display:flex; align-items:center; gap:.5rem; margin-bottom:.4rem; font-size:.8rem;">
            <span style="width:36px; height:14px; background:<?= $color ?>; border-radius:99px; display:inline-block;"></span>
            <span style="color:<?= $color ?>; font-weight:600;"><?= $range ?></span>
            <span style="color:var(--text-muted);"><?= $label ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </aside>

    <!-- ── PRODUCTS ── -->
    <div>
      <?php if (empty($products)): ?>
        <div style="text-align:center; padding:4rem 2rem; color:var(--text-muted);">
          <div style="font-size:3rem; margin-bottom:1rem;">🌱</div>
          <h3>No eco products match your filters</h3>
          <p>Try lowering the eco score or <a href="eco-filter.php">resetting filters</a>.</p>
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
              $q = http_build_query(array_merge($_GET, ['page' => $i]));
            ?>
              <a href="?<?= $q ?>"
                style="padding:.45rem .85rem; border-radius:var(--radius); font-size:.85rem; font-weight:500;
                        background:<?= $active ? '#2E7D32' : 'var(--bg)' ?>;
                        color:<?= $active ? '#fff' : 'var(--text)' ?>;
                        border:1px solid <?= $active ? '#2E7D32' : 'var(--border)' ?>;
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