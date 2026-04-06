<?php
// config/app.php
// Global application settings
date_default_timezone_set('Africa/Nairobi');
define('APP_NAME',    'EcoMart');
// Automatically detect the correct domain (localhost or ngrok)
$protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$domain = $_SERVER['HTTP_HOST'];
define('APP_URL', $protocol . $domain . '/ecomart');
define('APP_VERSION', '1.0.0');

define('GEMINI_API_KEY', 'AIzaSyBGIQ5kwqeCZToEyzdfFOnAPq9u-ieoPCE');

// Session settings
define('SESSION_LIFETIME', 3600); // 1 hour in seconds

// Upload settings
define('UPLOAD_DIR',      __DIR__ . '/../assets/images/uploads/');
define('UPLOAD_URL',      APP_URL . '/assets/images/uploads/');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_TYPES',   ['image/jpeg', 'image/png', 'image/webp']);

// Pagination
define('PRODUCTS_PER_PAGE', 12);

// Currency
define('DEFAULT_CURRENCY',        'KES');
define('DEFAULT_CURRENCY_SYMBOL', 'KSh');

// Supported languages
define('SUPPORTED_LANGS', ['en' => 'English', 'sw' => 'Kiswahili', 'fr' => 'Français']);
define('DEFAULT_LANG',    'en');
