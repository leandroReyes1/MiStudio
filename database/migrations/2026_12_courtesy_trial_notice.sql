-- =============================================================================
--  Migración MySQL 8.x: Registro de aviso por vencimiento de prueba / cortesía
--  Uso en VPS: mysql -u mistudio_user -p mistudio < database/migrations/2026_12_courtesy_trial_notice.sql
-- =============================================================================

SET @db = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'trial_reminder_sent_at') = 0,
    'ALTER TABLE tenants ADD COLUMN trial_reminder_sent_at DATETIME NULL AFTER subscription_expires_at',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
