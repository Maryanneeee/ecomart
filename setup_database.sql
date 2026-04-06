-- ============================================================
-- EcoMart Database Setup
-- Run this in phpMyAdmin → SQL tab, or via MySQL CLI:
--   mysql -u root -p < setup_database.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS ecomart
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE ecomart;

-- ─────────────────────────────────────────
-- 1. USERS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name                VARCHAR(255)  NOT NULL,
  email               VARCHAR(255)  NOT NULL UNIQUE,
  password_hash       VARCHAR(255)  NOT NULL,
  phone               VARCHAR(20)   DEFAULT NULL COMMENT 'For M-Pesa',
  role                ENUM('customer','seller','admin') DEFAULT 'customer',
  preferred_lang      ENUM('en','sw','fr') DEFAULT 'en',
  region              VARCHAR(100)  DEFAULT NULL COMMENT 'e.g. Nairobi, Mombasa',
  country_code        CHAR(2)       DEFAULT 'KE',
  avatar_url          VARCHAR(500)  DEFAULT NULL,
  sustainability_pref TINYINT       DEFAULT 5 COMMENT '1-10 eco preference',
  mood_state          VARCHAR(50)   DEFAULT NULL COMMENT 'AI-detected: excited|budget|gifting|exploratory',
  ai_profile_json     JSON          DEFAULT NULL COMMENT 'Dynamic AI profile blob',
  email_verified      TINYINT(1)    DEFAULT 0,
  is_active           TINYINT(1)    DEFAULT 1,
  created_at          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- 2. CATEGORIES
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS categories (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100)  NOT NULL,
  slug        VARCHAR(100)  NOT NULL UNIQUE,
  icon        VARCHAR(100)  DEFAULT NULL COMMENT 'Emoji or icon class',
  parent_id   INT UNSIGNED  DEFAULT NULL,
  sort_order  TINYINT       DEFAULT 0,
  FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- 3. PRODUCTS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS products (
  id                  INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
  seller_id           INT UNSIGNED  NOT NULL,
  category_id         INT UNSIGNED  DEFAULT NULL,
  name                VARCHAR(500)  NOT NULL,
  slug                VARCHAR(500)  NOT NULL UNIQUE,
  description         TEXT          DEFAULT NULL,
  price               DECIMAL(12,2) NOT NULL,
  original_price      DECIMAL(12,2) DEFAULT NULL COMMENT 'For showing discounts',
  currency            CHAR(3)       DEFAULT 'KES',
  stock_qty           INT           DEFAULT 0,
  images_json         JSON          DEFAULT NULL COMMENT 'Array of image paths',
  eco_score           TINYINT       DEFAULT 0  COMMENT '0-100',
  ethical_sourcing    TINYINT(1)    DEFAULT 0,
  carbon_footprint    DECIMAL(8,2)  DEFAULT NULL COMMENT 'kg CO2',
  is_local            TINYINT(1)    DEFAULT 0  COMMENT 'Locally made product',
  origin_city         VARCHAR(100)  DEFAULT NULL,
  origin_country      CHAR(2)       DEFAULT 'KE',
  blockchain_cert     VARCHAR(255)  DEFAULT NULL,
  tags                JSON          DEFAULT NULL,
  status              ENUM('active','inactive','pending') DEFAULT 'pending',
  view_count          INT           DEFAULT 0,
  created_at          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (seller_id)   REFERENCES users(id)       ON DELETE CASCADE,
  FOREIGN KEY (category_id) REFERENCES categories(id)  ON DELETE SET NULL,
  INDEX idx_category  (category_id),
  INDEX idx_eco_score (eco_score),
  INDEX idx_status    (status),
  INDEX idx_seller    (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- 4. USER BEHAVIOR EVENTS (AI Training Data)
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS user_events (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED    NOT NULL,
  product_id  INT UNSIGNED    DEFAULT NULL,
  event_type  ENUM('view','click','cart','purchase','search','wishlist','share') NOT NULL,
  session_id  VARCHAR(100)    DEFAULT NULL,
  search_query VARCHAR(255)   DEFAULT NULL,
  metadata    JSON            DEFAULT NULL COMMENT 'scroll_depth, time_spent, etc.',
  created_at  TIMESTAMP       DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
  INDEX idx_user_time (user_id, created_at),
  INDEX idx_product   (product_id),
  INDEX idx_event     (event_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- 5. CART
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cart_items (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  product_id  INT UNSIGNED NOT NULL,
  quantity    INT          DEFAULT 1,
  added_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY  unique_cart  (user_id, product_id),
  FOREIGN KEY (user_id)   REFERENCES users(id)    ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- 6. ORDERS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS orders (
  id              INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED  NOT NULL,
  status          ENUM('pending','paid','processing','shipped','delivered','cancelled') DEFAULT 'pending',
  total_amount    DECIMAL(12,2) NOT NULL,
  currency        CHAR(3)       DEFAULT 'KES',
  payment_method  ENUM('mpesa','card','paypal','cash') DEFAULT 'mpesa',
  mpesa_receipt   VARCHAR(100)  DEFAULT NULL,
  shipping_addr   TEXT          DEFAULT NULL,
  notes           TEXT          DEFAULT NULL,
  created_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_user   (user_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_items (
  id          INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
  order_id    INT UNSIGNED  NOT NULL,
  product_id  INT UNSIGNED  NOT NULL,
  quantity    INT           NOT NULL,
  unit_price  DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- 7. REVIEWS
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS reviews (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id      INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  rating          TINYINT      NOT NULL CHECK (rating BETWEEN 1 AND 5),
  title           VARCHAR(255) DEFAULT NULL,
  content         TEXT         DEFAULT NULL,
  ai_fraud_score  DECIMAL(4,2) DEFAULT 0.00 COMMENT '0=legit, 1=bot',
  sentiment_score DECIMAL(4,2) DEFAULT NULL COMMENT '-1 negative to +1 positive',
  is_verified     TINYINT(1)   DEFAULT 0 COMMENT 'Verified purchase',
  is_hidden       TINYINT(1)   DEFAULT 0 COMMENT 'Hidden by fraud filter',
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_review (product_id, user_id),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- 8. GROUP BUYS (Social Commerce)
-- ─────────────────────────────────────────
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

-- ─────────────────────────────────────────
-- 9. WISHLIST
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS wishlists (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  product_id  INT UNSIGNED NOT NULL,
  added_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY  unique_wish  (user_id, product_id),
  FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- 10. SEED DATA — Categories
-- ─────────────────────────────────────────
INSERT IGNORE INTO categories (name, slug, icon, sort_order) VALUES
  ('Fashion & Clothing',  'fashion',     '👗', 1),
  ('Electronics',         'electronics', '📱', 2),
  ('Home & Living',       'home',        '🏠', 3),
  ('Food & Groceries',    'food',        '🛒', 4),
  ('Beauty & Health',     'beauty',      '💄', 5),
  ('Sports & Outdoors',   'sports',      '⚽', 6),
  ('Books & Education',   'books',       '📚', 7),
  ('Eco & Sustainable',   'eco',         '🌿', 8);

-- ─────────────────────────────────────────
-- 11. SEED DATA — Admin User
-- password = 'admin123' (bcrypt)
-- ─────────────────────────────────────────
INSERT IGNORE INTO users (name, email, password_hash, role, email_verified) VALUES
  ('Admin', 'admin@ecomart.com',
   '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
   'admin', 1);

-- Done! ✅
SELECT 'Database setup complete!' AS message;
