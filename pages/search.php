<?php
// pages/search.php — Product listing, search, and filter page
require_once __DIR__ . '/../includes/bootstrap.php';

$pageTitle = 'Shop Products';
$db = getDB();

// ── Query parameters ──────────────────────────────────────────
$q         = trim($_GET['q']        ?? '');
$catSlug   = trim($_GET['cat']      ?? '');
$ecoMin    = max(0, min(100, (int)($_GET['eco_min'] ?? 0)));
$priceMin  = (int)($_GET['price_min'] ?? 0); // WIRED UP!
$priceMax  = (int)($_GET['price_max'] ?? 0); // WIRED UP!
$sortBy    = $_GET['sort'] ?? 'popular';
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = PRODUCTS_PER_PAGE;

// ── Build WHERE clause ────────────────────────────────────────
$where  = ["p.status = 'active'"];
$params = [];

if ($q) {
  $where[]  = "(p.name LIKE ? OR p.description LIKE ?)";
  $params[] = "%{$q}%";
  $params[] = "%{$q}%";
}

if ($catSlug) {
  $where[]  = "c.slug = ?";
  $params[] = $catSlug;
}

if ($ecoMin > 0) {
  $where[]  = "p.eco_score >= ?";
  $params[] = $ecoMin;
}

if ($priceMin > 0) {
  $where[]  = "p.price >= ?";
  $params[] = $priceMin;
}

if ($priceMax > 0) {
  $where[]  = "p.price <= ?";
  $params[] = $priceMax;
}

$whereSQL = implode(' AND ', $where);

// ── Sort ──────────────────────────────────────────────────────
$orderSQL = match ($sortBy) {
  'price_asc'  => 'p.price ASC',
  'price_desc' => 'p.price DESC',
  'newest'     => 'p.created_at DESC',
  'eco'        => 'p.eco_score DESC',
  'rating'     => 'avg_rating DESC',
  default      => '(p.view_count * 0.4 + p.eco_score * 0.6) DESC',
};

// ── Count total ───────────────────────────────────────────────
$countSQL  = "SELECT COUNT(*) FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE {$whereSQL}";
$countStmt = $db->prepare($countSQL);
$countStmt->execute($params);
$total     = (int)$countStmt->fetchColumn();
$paging    = paginate($total, $perPage, $page);

// ── Fetch products ────────────────────────────────────────────
$sql = "
    SELECT p.*, c.name AS category_name, c.slug AS category_slug,
           COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id AND r.is_hidden = 0), 0) AS avg_rating,
           COALESCE((SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id AND r.is_hidden = 0), 0) AS review_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE {$whereSQL}
    ORDER BY {$orderSQL}
    LIMIT {$perPage} OFFSET {$paging['offset']}
";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// ── Track search event ────────────────────────────────────────
if ($q) trackEvent('search', null, ['query' => $q]);

// ── All categories for sidebar ────────────────────────────────
$categories = $db->query("SELECT * FROM categories WHERE parent_id IS NULL ORDER BY sort_order")->fetchAll();

// ── Current category info ─────────────────────────────────────
$currentCat = null;
if ($catSlug) {
  $s = $db->prepare("SELECT * FROM categories WHERE slug = ?");
  $s->execute([$catSlug]);
  $currentCat = $s->fetch();
  if ($currentCat) $pageTitle = $currentCat['name'];
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="padding-top:1.5rem; padding-bottom:3rem;">

  <div style="margin-bottom:1.5rem;">
    <?php if ($q): ?>
      <h1 style="font-size:1.4rem; font-weight:700; color:var(--primary);">
        Search results for "<em><?= e($q) ?></em>"
        <span style="font-size:1rem; font-weight:400; color:var(--text-muted);">(<?= number_format($total) ?> products)</span>
      </h1>
    <?php elseif ($currentCat): ?>
      <h1 style="font-size:1.4rem; font-weight:700; color:var(--primary);">
        <?= e($currentCat['icon'] ?? '') ?> <?= e($currentCat['name']) ?>
        <span style="font-size:1rem; font-weight:400; color:var(--text-muted);">(<?= number_format($total) ?> products)</span>
      </h1>
    <?php else: ?>
      <h1 style="font-size:1.4rem; font-weight:700; color:var(--primary);">
        All Products
        <span style="font-size:1rem; font-weight:400; color:var(--text-muted);">(<?= number_format($total) ?>)</span>
      </h1>
    <?php endif; ?>
  </div>

  <div style="display:grid; grid-template-columns:260px 1fr; gap:2rem; align-items:start;">

    <aside class="filter-sidebar">
      <form method="GET" action="" id="filterForm">
        <?php if ($q): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>

        <div class="filter-section">
          <h3 class="filter-title">📦 Categories</h3>
          <a href="<?= url('pages/search.php' . ($q ? '?q=' . urlencode($q) : '')) ?>"
            class="filter-cat-link <?= !$catSlug ? 'active' : '' ?>">
            All Categories
          </a>
          <?php foreach ($categories as $cat): ?>
            <a href="?cat=<?= e($cat['slug']) ?><?= $q ? '&q=' . urlencode($q) : '' ?>"
              class="filter-cat-link <?= $catSlug === $cat['slug'] ? 'active' : '' ?>">
              <?= e($cat['icon'] ?? '') ?> <?= e($cat['name']) ?>
            </a>
          <?php endforeach; ?>
          <?php if ($catSlug): ?>
            <input type="hidden" name="cat" value="<?= e($catSlug) ?>">
          <?php endif; ?>
        </div>

        <div class="filter-section">
          <h3 class="filter-title">🌿 Eco Score</h3>
          <div style="padding:0 .25rem;">
            <input type="range" name="eco_min" id="ecoSlider"
              min="0" max="100" step="5"
              value="<?= $ecoMin ?>"
              style="width:100%; accent-color:var(--accent);"
              oninput="document.getElementById('ecoVal').textContent=this.value">
            <div style="display:flex; justify-content:space-between; font-size:.78rem; color:var(--text-muted); margin-top:.3rem;">
              <span>Min: <strong id="ecoVal"><?= $ecoMin ?></strong>/100</span>
              <span style="color:var(--accent);">🌿 Higher = Greener</span>
            </div>
          </div>
        </div>

        <div class="filter-section">
          <h3 class="filter-title">💰 Price Range</h3>
          <div style="display:flex; gap:.5rem; align-items:center;">
            <input type="number" name="price_min" placeholder="Min"
              value="<?= $priceMin ?: '' ?>"
              class="form-input" style="padding:.4rem .5rem; font-size:.82rem;">
            <span style="color:var(--text-muted);">—</span>
            <input type="number" name="price_max" placeholder="Max"
              value="<?= $priceMax ?: '' ?>"
              class="form-input" style="padding:.4rem .5rem; font-size:.82rem;">
          </div>
        </div>

        <button type="submit" class="btn btn--secondary btn--full" style="margin-top:.5rem;">Apply Filters</button>
        <a href="<?= url('pages/search.php') ?>" class="btn btn--outline-dark btn--full" style="margin-top:.5rem;">Clear All</a>
      </form>
    </aside>

    <div>
      <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:1.25rem; flex-wrap:wrap; gap:.75rem;">
        <p style="font-size:.875rem; color:var(--text-muted);">
          Showing <?= number_format($paging['offset'] + 1) ?>–<?= number_format(min($paging['offset'] + $perPage, $total)) ?> of <?= number_format($total) ?>
        </p>
        <div style="display:flex; align-items:center; gap:.75rem;">
          <?php if ($ecoMin > 0): ?>
            <span class="badge-eco">🌿 Eco ≥ <?= $ecoMin ?></span>
          <?php endif; ?>
          <?php if ($priceMin > 0 || $priceMax > 0): ?>
            <span class="badge-eco" style="background:#E3F2FD; color:#1565C0;">💰 Price Filtered</span>
          <?php endif; ?>
          <select class="form-select" style="width:auto; padding:.4rem .75rem; font-size:.875rem;"
            onchange="applySortChange(this.value)">
            <?php $sorts = ['popular' => 'Most Popular', 'newest' => 'Newest', 'price_asc' => 'Price: Low→High', 'price_desc' => 'Price: High→Low', 'eco' => 'Eco Score', 'rating' => 'Top Rated']; ?>
            <?php foreach ($sorts as $val => $label): ?>
              <option value="<?= $val ?>" <?= $sortBy === $val ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <?php if (empty($products)): ?>
        <div style="text-align:center; padding:4rem 2rem; background:#fff; border-radius:var(--radius-lg); border:1px solid var(--border);">
          <div style="font-size:3rem; margin-bottom:1rem;">🔍</div>
          <h3 style="color:var(--primary); margin-bottom:.5rem;">No products found</h3>
          <p style="color:var(--text-muted); margin-bottom:1.5rem;">
            <?= $q ? 'Try different keywords or remove some filters.' : 'No products match your current filters.' ?>
          </p>
          <a href="<?= url('pages/search.php') ?>" class="btn btn--secondary">Browse All Products</a>
        </div>
      <?php else: ?>
        <div class="products-grid">
          <?php foreach ($products as $p):
            $eco   = ecoScoreLabel((int)$p['eco_score']);
            $image = getProductImage($p);
            $stars = round((float)$p['avg_rating']);
          ?>
            <div class="card product-card" data-eco-score="<?= (int)$p['eco_score'] ?>">

              <div class="product-card__img">
                <a href="<?= url('pages/product.php?id=' . $p['id']) ?>">
                  <img src="<?= e($image) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
                </a>
                <div class="product-card__badges">
                  <?php if ($p['eco_score'] >= 60): ?>
                    <span class="badge-eco">🌿 <?= (int)$p['eco_score'] ?></span>
                  <?php endif; ?>
                  <?php if ($p['blockchain_cert']): ?>
                    <span class="badge-verified">✅ Verified</span>
                  <?php endif; ?>
                  <?php if ($p['original_price'] && $p['original_price'] > $p['price']): ?>
                    <span class="badge-sale">-<?= round((1 - $p['price'] / $p['original_price']) * 100) ?>%</span>
                  <?php endif; ?>
                </div>
                <button class="product-card__wishlist"
                  onclick="toggleWishlist(<?= $p['id'] ?>, this)"
                  aria-label="Wishlist">🤍</button>
              </div>

              <div class="product-card__body">
                <p style="font-size:.75rem; color:var(--text-muted); margin-bottom:.25rem;"><?= e($p['category_name'] ?? '') ?></p>
                <p class="product-card__name">
                  <a href="<?= url('pages/product.php?id=' . $p['id']) ?>"><?= e($p['name']) ?></a>
                </p>
                <?php if ($p['review_count'] > 0): ?>
                  <div style="display:flex; align-items:center; gap:.35rem; margin-bottom:.4rem;">
                    <span style="color:#F59E0B; font-size:.85rem;">
                      <?= str_repeat('★', $stars) . str_repeat('☆', 5 - $stars) ?>
                    </span>
                    <span style="font-size:.75rem; color:var(--text-muted);">(<?= $p['review_count'] ?>)</span>
                  </div>
                <?php endif; ?>
                <div class="product-card__price">
                  <span class="price-current"><?= formatPrice((float)$p['price'], $p['currency']) ?></span>
                  <?php if ($p['original_price'] && $p['original_price'] > $p['price']): ?>
                    <span class="price-original"><?= formatPrice((float)$p['original_price'], $p['currency']) ?></span>
                  <?php endif; ?>
                </div>
                <?php if ($p['eco_score'] > 0): ?>
                  <div class="eco-bar">
                    <span>🌿</span>
                    <div class="eco-bar__track">
                      <div class="eco-bar__fill" style="width:<?= (int)$p['eco_score'] ?>%; background:<?= $eco['color'] ?>;"></div>
                    </div>
                    <span style="font-size:.72rem; color:<?= $eco['color'] ?>; font-weight:600;"><?= $eco['label'] ?></span>
                  </div>
                <?php endif; ?>
              </div>

              <div class="product-card__footer">
                <button class="btn btn--primary btn--full btn--sm"
                  data-cart-id="<?= $p['id'] ?>"
                  onclick="addToCart(<?= $p['id'] ?>)">
                  🛒 Add to Cart
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <?php if ($paging['total_pages'] > 1): ?>
          <div style="display:flex; justify-content:center; align-items:center; gap:.5rem; margin-top:2rem;">
            <?php
            // WIRED UP: Ensure prices carry over when clicking page 2, 3, etc.
            $baseUrl = '?' . http_build_query(array_filter([
              'q'         => $q,
              'cat'       => $catSlug,
              'eco_min'   => $ecoMin ?: null,
              'price_min' => $priceMin ?: null,
              'price_max' => $priceMax ?: null,
              'sort'      => $sortBy !== 'popular' ? $sortBy : null,
            ]));
            ?>
            <?php if ($paging['has_prev']): ?>
              <a href="<?= $baseUrl ?>&page=<?= $page - 1 ?>" class="btn btn--outline-dark btn--sm">← Prev</a>
            <?php endif; ?>
            <?php for ($i = max(1, $page - 2); $i <= min($paging['total_pages'], $page + 2); $i++): ?>
              <a href="<?= $baseUrl ?>&page=<?= $i ?>"
                class="btn btn--sm <?= $i === $page ? 'btn--secondary' : 'btn--outline-dark' ?>">
                <?= $i ?>
              </a>
            <?php endfor; ?>
            <?php if ($paging['has_next']): ?>
              <a href="<?= $baseUrl ?>&page=<?= $page + 1 ?>" class="btn btn--outline-dark btn--sm">Next →</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<style>
  .filter-sidebar {
    background: #fff;
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    padding: 1.25rem;
    position: sticky;
    top: calc(var(--nav-h) + var(--cat-h) + 1rem);
  }

  .filter-section {
    border-bottom: 1px solid var(--border);
    padding-bottom: 1.1rem;
    margin-bottom: 1.1rem;
  }

  .filter-section:last-child {
    border-bottom: none;
    margin-bottom: 0;
    padding-bottom: 0;
  }

  .filter-title {
    font-size: .82rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--text-muted);
    margin-bottom: .75rem;
  }

  .filter-cat-link {
    display: block;
    padding: .4rem .6rem;
    border-radius: var(--radius);
    font-size: .875rem;
    color: var(--text);
    transition: background var(--transition);
    margin-bottom: .2rem;
  }

  .filter-cat-link:hover {
    background: var(--bg);
  }

  .filter-cat-link.active {
    background: #E8F0FE;
    color: var(--primary);
    font-weight: 600;
  }

  .badge-verified {
    background: #E3F2FD;
    color: #1565C0;
    font-size: .7rem;
    font-weight: 700;
    padding: .2rem .5rem;
    border-radius: var(--radius-full);
    border: 1px solid #BBDEFB;
  }

  @media(max-width:768px) {
    .filter-sidebar {
      display: none;
    }

    div[style*="grid-template-columns:260px"] {
      display: block;
    }
  }
</style>

<script>
  function applySortChange(val) {
    const url = new URL(window.location);
    url.searchParams.set('sort', val);
    url.searchParams.delete('page');
    window.location = url.toString();
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>