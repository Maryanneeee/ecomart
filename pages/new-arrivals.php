<?php
// pages/new-arrivals.php — Recently added products
error_reporting(0);
require_once __DIR__ . '/../includes/bootstrap.php';

$db      = getDB();
$catId   = (int)($_GET['cat']   ?? 0);
$sort    = $_GET['sort']        ?? 'newest';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 24;
$offset  = ($page - 1) * $perPage;

$where  = ["p.status = 'active'", "p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"];
$params = [];

if ($catId > 0) {
  $where[] = "p.category_id = ?";
  $params[] = $catId;
}

$orderBy = match ($sort) {
  'eco'        => 'p.eco_score DESC',
  'price_asc'  => 'p.price ASC',
  'price_desc' => 'p.price DESC',
  default      => 'p.created_at DESC',
};

$whereSQL   = implode(' AND ', $where);
$countStmt  = $db->prepare("SELECT COUNT(*) FROM products p WHERE $whereSQL");
$countStmt->execute($params);
$total      = (int)$countStmt->fetchColumn();

// If no products in last 30 days, show all sorted by newest
if ($total === 0) {
  $where  = ["p.status = 'active'"];
  $params = [];
  if ($catId > 0) {
    $where[] = "p.category_id = ?";
    $params[] = $catId;
  }
  $whereSQL  = implode(' AND ', $where);
  $countStmt = $db->prepare("SELECT COUNT(*) FROM products p WHERE $whereSQL");
  $countStmt->execute($params);
  $total = (int)$countStmt->fetchColumn();
}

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

$categories = $db->query("SELECT id, name, icon FROM categories WHERE parent_id IS NULL ORDER BY sort_order")->fetchAll();

$pageTitle = 'New Arrivals';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="padding-top:1.5rem; padding-bottom:4rem;">

  <!-- Header -->
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:1.5rem; flex-wrap:wrap; gap:1rem;">
    <div>
      <h1 style="font-size:1.6rem; margin:0;">🆕 New Arrivals</h1>
      <p style="color:var(--text-muted); margin:.25rem 0 0; font-size:.88rem;">
        The latest products on EcoMart — <?= $total ?> item<?= $total !== 1 ? 's' : '' ?>
      </p>
    </div>

    <!-- Sort & category filters -->
    <form method="GET" style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center;">
      <select name="cat" class="form-input" style="font-size:.85rem; width:auto;" onchange="this.form.submit()">
        <option value="0">All Categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= $c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>>
            <?= e($c['icon'] ?? '') ?> <?= e($c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <select name="sort" class="form-input" style="font-size:.85rem; width:auto;" onchange="this.form.submit()">
        <option value="newest" <?= $sort === 'newest'    ? 'selected' : '' ?>>Newest First</option>
        <option value="eco" <?= $sort === 'eco'       ? 'selected' : '' ?>>Eco Score</option>
        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low→High</option>
        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High→Low</option>
      </select>
    </form>
  </div>

  <!-- Category pills -->
  <div style="display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1.5rem;">
    <a href="new-arrivals.php"
      style="padding:.35rem .85rem; border-radius:99px; font-size:.82rem; text-decoration:none;
              background:<?= $catId === 0 ? 'var(--primary)' : 'var(--bg)' ?>;
              color:<?= $catId === 0 ? '#fff' : 'var(--text)' ?>;
              border:1px solid <?= $catId === 0 ? 'var(--primary)' : 'var(--border)' ?>;">
      All
    </a>
    <?php foreach ($categories as $c): ?>
      <a href="?cat=<?= $c['id'] ?>"
        style="padding:.35rem .85rem; border-radius:99px; font-size:.82rem; text-decoration:none;
                background:<?= $catId === (int)$c['id'] ? 'var(--primary)' : 'var(--bg)' ?>;
                color:<?= $catId === (int)$c['id'] ? '#fff' : 'var(--text)' ?>;
                border:1px solid <?= $catId === (int)$c['id'] ? 'var(--primary)' : 'var(--border)' ?>;">
        <?= e($c['icon'] ?? '') ?> <?= e($c['name']) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Products grid -->
  <?php if (empty($products)): ?>
    <div style="text-align:center; padding:4rem 2rem; color:var(--text-muted);">
      <div style="font-size:3rem; margin-bottom:1rem;">📦</div>
      <h3>No products yet</h3>
      <p><a href="<?= url() ?>">Browse the homepage</a> instead.</p>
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>