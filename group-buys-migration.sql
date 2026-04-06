-- Group Buys migration — run once in phpMyAdmin or PowerShell
-- Creates tables if missing and seeds 6 sample group buys

CREATE TABLE IF NOT EXISTS group_buys (
  id              INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
  product_id      INT UNSIGNED  NOT NULL,
  created_by      INT UNSIGNED  NOT NULL,
  discount_price  DECIMAL(12,2) NOT NULL,
  min_buyers      INT           DEFAULT 5,
  current_buyers  INT           DEFAULT 0,
  status          ENUM('open','fulfilled','expired') DEFAULT 'open',
  expires_at      TIMESTAMP     NOT NULL,
  created_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS group_buy_participants (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_buy_id INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  joined_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_participant (group_buy_id, user_id),
  FOREIGN KEY (group_buy_id) REFERENCES group_buys(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)      REFERENCES users(id)      ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed 6 group buys using real products from the DB
-- Uses products with original_price set (discounted ones)
INSERT IGNORE INTO group_buys (product_id, created_by, discount_price, min_buyers, current_buyers, status, expires_at)
SELECT 
  p.id,
  p.seller_id,
  ROUND(p.price * 0.80, 2),   -- extra 20% off for group
  FLOOR(5 + RAND() * 16),      -- 5–20 buyers needed
  FLOOR(1 + RAND() * 8),       -- 1–8 already joined
  'open',
  DATE_ADD(NOW(), INTERVAL FLOOR(2 + RAND() * 12) DAY)
FROM products p
WHERE p.status = 'active'
  AND p.original_price IS NOT NULL
  AND p.original_price > p.price
ORDER BY (1 - p.price/p.original_price) DESC
LIMIT 6;
