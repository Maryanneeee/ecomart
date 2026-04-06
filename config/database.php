<?php
// config/database.php
// Updated to enforce utf8mb4 for emoji and special character support

define('DB_HOST', 'localhost');
define('DB_NAME', 'ecomart'); // Change if your DB name is different
define('DB_USER', 'root');
define('DB_PASS', '');

function getDB()
{
    static $pdo = null;
    if ($pdo === null) {
        // The charset=utf8mb4 parameter is required for emojis
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

            // ── NEW: Force MySQL to use East African Time (UTC+3) ──
            $pdo->exec("SET time_zone = '+03:00';");
        } catch (PDOException $e) {
            // Fails gracefully if XAMPP MySQL is down
            die('Database connection failed: ' . $e->getMessage());
        }
    }
    return $pdo;
}
