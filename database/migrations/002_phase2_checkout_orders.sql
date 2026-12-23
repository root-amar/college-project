-- Repeatable Phase 2 migration for existing Phase 1 databases (MySQL 8.0+ / MariaDB 10.4+)
-- Safe to run multiple times without discarding existing data.

SET NAMES utf8mb4;

-- 1. Ensure orders.order_reference exists, backfilling any legacy rows before enforcing NOT NULL + UNIQUE
SET @has_order_reference := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND COLUMN_NAME = 'order_reference'
);
SET @sql := IF(
  @has_order_reference = 0,
  'ALTER TABLE `orders` ADD COLUMN `order_reference` VARCHAR(32) NULL AFTER `id`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE `orders`
SET `order_reference` = CONCAT('FB-LEGACY-', `id`)
WHERE `id` > 0 AND (`order_reference` IS NULL OR `order_reference` = '');

ALTER TABLE `orders`
  MODIFY COLUMN `order_reference` VARCHAR(32) NOT NULL;

SET @has_uq_order_ref := (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND INDEX_NAME = 'uq_orders_reference'
);
SET @sql := IF(
  @has_uq_order_ref = 0,
  'ALTER TABLE `orders` ADD UNIQUE KEY `uq_orders_reference` (`order_reference`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Add customer_email column if missing
SET @has_customer_email := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND COLUMN_NAME = 'customer_email'
);
SET @sql := IF(
  @has_customer_email = 0,
  'ALTER TABLE `orders` ADD COLUMN `customer_email` VARCHAR(190) NOT NULL DEFAULT '''' AFTER `customer_name`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Expand payment_method enum to include simulated_demo while keeping legacy values
ALTER TABLE `orders`
  MODIFY COLUMN `payment_method` ENUM('cash_on_delivery', 'simulated_demo', 'demo_card_placeholder') NOT NULL DEFAULT 'cash_on_delivery';

-- 4. Add confirmation_token_hash column if missing
SET @has_token_hash := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND COLUMN_NAME = 'confirmation_token_hash'
);
SET @sql := IF(
  @has_token_hash = 0,
  'ALTER TABLE `orders` ADD COLUMN `confirmation_token_hash` CHAR(64) NOT NULL DEFAULT '''' AFTER `total_amount`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. Add idempotency_key column and unique index if missing
SET @has_idempotency_key := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND COLUMN_NAME = 'idempotency_key'
);
SET @sql := IF(
  @has_idempotency_key = 0,
  'ALTER TABLE `orders` ADD COLUMN `idempotency_key` VARCHAR(64) DEFAULT NULL AFTER `confirmation_token_hash`',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_uq_idempotency := (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND INDEX_NAME = 'uq_orders_idempotency_key'
);
SET @sql := IF(
  @has_uq_idempotency = 0,
  'ALTER TABLE `orders` ADD UNIQUE KEY `uq_orders_idempotency_key` (`idempotency_key`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
