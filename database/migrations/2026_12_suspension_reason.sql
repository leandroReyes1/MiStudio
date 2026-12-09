-- =============================================================================
--  Migración MySQL 8.x: Motivo de suspensión configurable desde MiStudio Control
-- =============================================================================

SET @db = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'suspension_reason') = 0,
    'ALTER TABLE tenants ADD COLUMN suspension_reason VARCHAR(255) NULL AFTER subscription_status',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
