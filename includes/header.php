<?php
// includes/header.php
// Usage: require_once '../includes/header.php';
// Set $pageTitle before including this file.

$pageTitle = $pageTitle ?? APP_NAME;
$user      = currentUser();
$cartQty   = cartCount();
?>
<!DOCTYPE html>
<html lang="<?= e($_SESSION['lang'] ?? DEFAULT_LANG) ?>">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= APP_NAME ?></title>
  <meta name="description" content="EcoMart — Africa's AI-powered sustainable marketplace">
  <meta name="app-url" content="<?= APP_URL ?>">

  <link rel="icon" href="<?= url('assets/images/favicon.png') ?>" type="image/png">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="<?= url('assets/css/main.css') ?>">

  <?php if (!empty($extraStyles)) echo $extraStyles; ?>
</head>

<body>

  <div class="flash-container" id="flashContainer">
    <?= renderFlash() ?>
  </div>

  <header class="navbar">
    <div class="container navbar__inner">

      <a href="<?= url() ?>" class="navbar__logo">
        <span class="logo-icon">🌿</span>
        <span class="logo-text"><?= APP_NAME ?></span>
      </a>

      <form class="navbar__search" action="<?= url('pages/search.php') ?>" method="GET" role="search">
        <input
          type="search"
          name="q"
          class="search-input"
          placeholder="Search products, brands, categories…"
          value="<?= e($_GET['q'] ?? '') ?>"
          autocomplete="off"
          aria-label="Search products">
        <button type="submit" class="search-btn" aria-label="Search">🔍</button>
      </form>

      <nav class="navbar__actions" aria-label="User navigation">

        <div id="google_translate_element" style="display: none;"></div>
        <script type="text/javascript">
          function googleTranslateElementInit() {
            new google.translate.TranslateElement({
              pageLanguage: 'en',
              includedLanguages: 'en,fr,sw',
              autoDisplay: false
            }, 'google_translate_element');
          }
        </script>
        <script type="text/javascript" src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" defer></script>
        <style>
          .skiptranslate iframe,
          .goog-te-banner-frame {
            display: none !important;
          }

          body {
            top: 0px !important;
          }
        </style>

        <div class="lang-switcher">
          <button class="icon-btn" id="langBtn" aria-label="Switch language">🌐</button>
          <div class="lang-dropdown" id="langDropdown">
            <?php foreach (SUPPORTED_LANGS as $code => $label): ?>
              <a href="<?= url('api/set-lang.php?lang=' . $code) ?>"
                class="lang-option <?= ($code === ($_SESSION['lang'] ?? 'en')) ? 'active' : '' ?>"
                data-lang="<?= e($code) ?>">
                <?= e($label) ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <script>
          document.addEventListener('DOMContentLoaded', function() {
            const langLinks = document.querySelectorAll('.lang-option');

            langLinks.forEach(link => {
              link.addEventListener('click', function(e) {
                e.preventDefault(); // Stop the page from reloading

                const langCode = this.getAttribute('data-lang');
                const backendUrl = this.getAttribute('href');

                // A. Trigger the hidden Google Translate engine
                const googleSelect = document.querySelector('select.goog-te-combo');
                if (googleSelect) {
                  googleSelect.value = langCode;
                  googleSelect.dispatchEvent(new Event('change'));
                }

                // B. Update your PHP session silently in the background
                fetch(backendUrl);

                // C. Update the 'active' styling in your custom dropdown
                langLinks.forEach(l => l.classList.remove('active'));
                this.classList.add('active');

                // D. Hide dropdown after clicking
                const dropdown = document.getElementById('langDropdown');
                if (dropdown) dropdown.classList.remove('show');
              });
            });
          });
        </script>

        <a href="<?= url('pages/wishlist.php') ?>" class="icon-btn" aria-label="Wishlist">
          ❤️
        </a>

        <a href="<?= url('pages/cart.php') ?>" class="icon-btn cart-btn" aria-label="Shopping cart">
          🛒
          <?php if ($cartQty > 0): ?>
            <span class="badge" id="cartBadge"><?= $cartQty ?></span>
          <?php endif; ?>
        </a>

        <?php if ($user): ?>
          <div class="user-menu">
            <button class="icon-btn user-btn" id="userMenuBtn" aria-label="My account">
              <span class="avatar"><?= mb_strtoupper(mb_substr($user['name'], 0, 1)) ?></span>
            </button>
            <div class="user-dropdown" id="userDropdown">
              <div class="user-info">
                <strong><?= e($user['name']) ?></strong>
                <small><?= e($user['email']) ?></small>
              </div>
              <hr>
              <a href="<?= url('pages/account.php') ?>">👤 My Account</a>
              <a href="<?= url('pages/orders.php') ?>">📦 My Orders</a>
              <a href="<?= url('pages/wishlist.php') ?>">❤️ Wishlist</a>
              <?php if ($user['role'] === 'seller' || $user['role'] === 'admin'): ?>
                <hr>
                <a href="<?= url('pages/dashboard.php') ?>">📊 Dashboard</a>
              <?php endif; ?>
              <hr>
              <a href="<?= url('api/logout.php') ?>" class="logout-link">🚪 Sign Out</a>
            </div>
          </div>
        <?php else: ?>
          <a href="<?= url('pages/login.php') ?>" class="btn btn--outline btn--sm">Sign In</a>
          <a href="<?= url('pages/register.php') ?>" class="btn btn--primary btn--sm">Register</a>
        <?php endif; ?>
      </nav>

      <button class="mobile-menu-toggle" id="mobileMenuBtn" aria-label="Toggle menu">☰</button>
    </div>

    <nav class="cat-nav" aria-label="Product categories">
      <div class="container cat-nav__inner">
        <?php
        try {
          $db   = getDB();
          $cats = $db->query('SELECT * FROM categories WHERE parent_id IS NULL ORDER BY sort_order')->fetchAll();
          foreach ($cats as $cat): ?>
            <a href="<?= url('pages/category.php?slug=' . e($cat['slug'])) ?>" class="cat-nav__link">
              <?= e($cat['icon'] ?? '') ?> <?= e($cat['name']) ?>
            </a>
        <?php endforeach;
        } catch (Exception $e) { /* DB not ready yet */
        }
        ?>
        <a href="<?= url('pages/group-buys.php') ?>" class="cat-nav__link cat-nav__link--group-buys">
          👥 Group Buys
          <a href="<?= url('pages/eco-filter.php') ?>" class="cat-nav__link cat-nav__link--eco">
            🌍 Eco Filter
          </a>
      </div>
    </nav>
  </header>

  <main class="main-content">