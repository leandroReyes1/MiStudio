-- =============================================================================
--  Migración MySQL 8.x: Recordatorios automáticos de renovación (Pago único)
--  Uso en VPS: mysql -u mistudio_user -p mistudio < database/migrations/2026_12_renewal_reminders.sql
-- =============================================================================

SET @db = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'renewal_notice_5d_sent_at') = 0,
    'ALTER TABLE tenants ADD COLUMN renewal_notice_5d_sent_at DATETIME NULL AFTER trial_reminder_sent_at',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'renewal_notice_1d_sent_at') = 0,
    'ALTER TABLE tenants ADD COLUMN renewal_notice_1d_sent_at DATETIME NULL AFTER renewal_notice_5d_sent_at',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'renewal_notice_0d_sent_at') = 0,
    'ALTER TABLE tenants ADD COLUMN renewal_notice_0d_sent_at DATETIME NULL AFTER renewal_notice_1d_sent_at',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
