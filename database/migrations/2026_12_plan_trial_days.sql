-- =============================================================================
--  Migración MySQL 8.x: Días de prueba gratuita configurables en Planes
-- =============================================================================

SET @db = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'subscription_plans' AND COLUMN_NAME = 'trial_days') = 0,
    'ALTER TABLE subscription_plans ADD COLUMN trial_days INT UNSIGNED NOT NULL DEFAULT 15 AFTER transaction_amount',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
