-- ============================================================================
-- MiStudio · Migración: Pago en efectivo en tienda y borradores online
-- ============================================================================
-- 1. Agrega en `tenants`:
--    - store_cash_pickup_enabled   TINYINT(1) NOT NULL DEFAULT 0
--    - store_cash_delivery_enabled TINYINT(1) NOT NULL DEFAULT 0
-- 2. Actualiza los ENUM de `product_orders` de forma idempotente:
--    - status         -> agrega 'draft_unpaid' (intención de pago online oculta)
--    - payment_method -> agrega 'cash' (pago en efectivo configurable)
--    - payment_status -> agrega 'cash_pending' (por cobrar en sucursal/domicilio)
-- ============================================================================

SET @has_cash_pickup := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tenants'
      AND COLUMN_NAME = 'store_cash_pickup_enabled'
);
SET @sql_cash_pickup := IF(
    @has_cash_pickup = 0,
    'ALTER TABLE tenants ADD COLUMN store_cash_pickup_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER products_delivery_enabled',
    'SELECT 1'
);
PREPARE stmt_cash_pickup FROM @sql_cash_pickup;
EXECUTE stmt_cash_pickup;
DEALLOCATE PREPARE stmt_cash_pickup;

SET @has_cash_delivery := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tenants'
      AND COLUMN_NAME = 'store_cash_delivery_enabled'
);
SET @sql_cash_delivery := IF(
    @has_cash_delivery = 0,
    'ALTER TABLE tenants ADD COLUMN store_cash_delivery_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER store_cash_pickup_enabled',
    'SELECT 1'
);
PREPARE stmt_cash_delivery FROM @sql_cash_delivery;
EXECUTE stmt_cash_delivery;
DEALLOCATE PREPARE stmt_cash_delivery;

ALTER TABLE product_orders
    MODIFY COLUMN status ENUM('draft_unpaid','pending','ready','delivered','cancelled') NOT NULL DEFAULT 'pending',
    MODIFY COLUMN payment_method ENUM('pay_at_branch','cash','mercado_pago') NOT NULL DEFAULT 'mercado_pago',
    MODIFY COLUMN payment_status ENUM('pending','cash_pending','paid','refunded') NOT NULL DEFAULT 'pending';
