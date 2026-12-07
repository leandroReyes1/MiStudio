-- =============================================================================
--  Migración MySQL 8.x: Stock de productos + Entrega en tienda / a domicilio
--  Uso en VPS: mysql -u mistudio_user -p mistudio < database/migrations/2026_12_products_stock_delivery.sql
-- =============================================================================

SET @db = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'products_pickup_enabled') = 0,
    'ALTER TABLE tenants ADD COLUMN products_pickup_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER enable_products',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'products_delivery_enabled') = 0,
    'ALTER TABLE tenants ADD COLUMN products_delivery_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER products_pickup_enabled',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'products' AND COLUMN_NAME = 'stock_quantity') = 0,
    'ALTER TABLE products ADD COLUMN stock_quantity INT UNSIGNED NOT NULL DEFAULT 10 AFTER price',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE product_orders
    MODIFY COLUMN pickup_method ENUM('branch_pickup', 'home_delivery') NOT NULL DEFAULT 'branch_pickup';

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'product_orders' AND COLUMN_NAME = 'delivery_address') = 0,
    'ALTER TABLE product_orders ADD COLUMN delivery_address JSON NULL AFTER pickup_method',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
