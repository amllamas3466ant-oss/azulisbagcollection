-- ============================================================
--  AZULIS DATABASE  (azulis_db)
--  phpMyAdmin:  http://localhost/phpmyadmin
--  -> Import tab -> choose database.sql -> Go
--  Safe to run again: existing tables and accounts are kept.
-- ============================================================

CREATE DATABASE IF NOT EXISTS azulis_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE azulis_db;

-- ------------------------------------------------------------
-- 1. CUSTOMERS  (normal website visitors)
--    Passwords are stored as bcrypt hashes in `password_hash`.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id              INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name       VARCHAR(120) NOT NULL,
    email           VARCHAR(190) NOT NULL,
    contact_number  VARCHAR(30) NOT NULL DEFAULT '',
    address         VARCHAR(255) NOT NULL DEFAULT '',
    username        VARCHAR(60) NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY users_email_unique (email),
    UNIQUE KEY users_username_unique (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. ADMINS  (a separate table = a separate login)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    id          INT(11) NOT NULL AUTO_INCREMENT,
    full_name   VARCHAR(100) NOT NULL,
    email       VARCHAR(150) NOT NULL,
    password    VARCHAR(255) NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. MESSAGES FROM THE CONTACT PAGE
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS contact_messages (
    id              INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name       VARCHAR(120) NOT NULL,
    email           VARCHAR(190) NOT NULL,
    contact_number  VARCHAR(30) NOT NULL DEFAULT '',
    subject         VARCHAR(40) NOT NULL,
    message         TEXT NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY contact_messages_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. ORDERS  (one row per checkout - only logged-in customers)
--    user_id is UNSIGNED because users.id is UNSIGNED; a foreign
--    key needs both columns to be exactly the same type.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS orders (
    id             INT(11) NOT NULL AUTO_INCREMENT,
    user_id        INT(10) UNSIGNED NOT NULL,
    customer_name  VARCHAR(120) NOT NULL,
    phone          VARCHAR(30) NOT NULL,
    address        TEXT NOT NULL,
    total          DECIMAL(10,2) NOT NULL,
    status         VARCHAR(20) NOT NULL DEFAULT 'Pending',
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY orders_user_id (user_id),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. ORDER ITEMS  (the bags inside each order)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_items (
    id            INT(11) NOT NULL AUTO_INCREMENT,
    order_id      INT(11) NOT NULL,
    product_id    INT(11) NOT NULL,
    product_name  VARCHAR(150) NOT NULL,
    price         DECIMAL(10,2) NOT NULL,
    quantity      INT(11) NOT NULL,
    PRIMARY KEY (id),
    KEY order_items_order_id (order_id),
    CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. DEFAULT ACCOUNTS
--    Passwords are bcrypt hashes, never plain text.
--    INSERT IGNORE keeps these statements safe to run twice.
-- ------------------------------------------------------------

-- Admin login -> admin_login.php
-- email: admin@azulis.com      password: Admin@123
INSERT IGNORE INTO admins (full_name, email, password) VALUES
    ('Azulis Admin', 'admin@azulis.com', '$2y$10$26g8g9IQFanNKaX2hFqdzuBL0RIK2dcZw8K3VI6UKgt6pbFqPDWqm');

-- Demo customer -> login.php (you can delete this row any time)
-- email: demo@azulis.com       password: User@123
INSERT IGNORE INTO users (full_name, email, contact_number, username, password_hash) VALUES
    ('Demo Customer', 'demo@azulis.com', '09171234567', 'demo', '$2y$10$ujIkrkxnQkbUjLOTbstEzez04yBZzzvilpvisX5oY1rvGELQd5Sk6');

-- ------------------------------------------------------------
-- 7. HIDDEN ITEMS  (bags the owner hid in the admin dashboard)
--    A row here means the bag is not shown in the shop.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hidden_products (
    product_id  INT(11) NOT NULL,
    hidden_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The owner name shown in the dashboard greeting (change it in Account).
UPDATE admins SET full_name = 'Marivic De Guzman' WHERE email = 'admin@azulis.com';

-- ------------------------------------------------------------
-- 8. PRODUCTS  (the catalog the admin can edit)
--    shop.php, the cart and checkout.php all read this table,
--    so a price change in the dashboard is what customers pay.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS products (
    id           INT(11) NOT NULL AUTO_INCREMENT,
    name         VARCHAR(120) NOT NULL,
    category     VARCHAR(20) NOT NULL DEFAULT 'handbags',
    tag          VARCHAR(40) NOT NULL DEFAULT '',
    price        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    image        VARCHAR(190) NOT NULL,
    dimensions   VARCHAR(60) NOT NULL DEFAULT '',
    material     VARCHAR(120) NOT NULL DEFAULT '',
    description  TEXT NOT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The nine bags the shop started with (INSERT IGNORE keeps this safe to re-run).
INSERT IGNORE INTO products (id, name, category, tag, price, image, dimensions, material, description) VALUES
    (1, 'Moira Classic — Blush Pink', 'handbags', 'Bestseller', 1299.00, 'Moira_Pink.jpg', '9.5" × 7" × 3.5"', 'Marikina Synthetic Leather', 'Two-way structured handbag with top handles and detachable strap.'),
    (2, 'Moira Classic — Sage Green', 'handbags', 'New Arrival', 1299.00, 'Moira_Green.jpg', '9.5" × 7" × 3.5"', 'Marikina Synthetic Leather', 'Soft pastel sage finish crafted for effortless day-to-night styling.'),
    (3, 'Moira Classic — Powder Blue', 'handbags', '', 1299.00, 'Moira_Blue.jpg', '9.5" × 7" × 3.5"', 'Marikina Synthetic Leather', 'Clean silhouette in serene powder blue with gold-tone hardware.'),
    (4, 'Maureen Crescent Bag', 'crossbody', 'Featured', 1150.00, 'crossbody2.jpg', '8" × 5" × 3"', 'Textured Leather & Woven Strap', 'Curved modern crescent silhouette with adjustable wide shoulder strap.'),
    (5, 'Life Begins After Coffee Tote', 'totes', '', 1450.00, 'Totebag1.jpg', '14" × 16"', 'Cotton Canvas', 'A reusable canvas tote featuring a coffee-inspired design.'),
    (6, 'Be Yourself Tote', 'totes', 'New Arrival', 1550.00, 'Totebag2.jpg', '14" × 16"', 'Cotton Canvas', 'A lightweight canvas tote with an original illustrated design.'),
    (7, 'Good Things Take Time Tote', 'totes', '', 1450.00, 'Totebag3.jpg', '14" × 16"', 'Cotton Canvas', 'A roomy canvas tote with a cheerful printed message.'),
    (8, 'Dream Big Tote', 'totes', '', 1550.00, 'Totebag4.jpg', '14" × 16"', 'Cotton Canvas', 'An everyday canvas tote with an uplifting printed design.'),
    (9, 'Maureen Crescent Bag — Cognac', 'crossbody', '', 1150.00, 'crossbody1.jpg', '8" × 5" × 3"', 'Textured Leather & Woven Strap', 'The Maureen crescent bag in cognac with a contrasting woven strap.');
