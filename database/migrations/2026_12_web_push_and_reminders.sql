-- ============================================================================
-- Migración: Notificaciones Web Push (VAPID) + Recordatorios de Citas al Admin
-- Fecha: 2026-12-14
-- ============================================================================

CREATE TABLE IF NOT EXISTS push_subscriptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    user_type ENUM('admin', 'staff', 'client') NOT NULL,
    user_id VARCHAR(120) NULL,
    staff_id INT UNSIGNED NULL,
    client_id INT UNSIGNED NULL,
    endpoint VARCHAR(512) NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    p256dh VARCHAR(255) NOT NULL,
    auth VARCHAR(255) NOT NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_push_tenant_endpoint (tenant_id, endpoint_hash),
    KEY idx_push_tenant_type (tenant_id, user_type),
    KEY idx_push_tenant_client (tenant_id, client_id),
    KEY idx_push_tenant_staff (tenant_id, staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Banderas en appointments para evitar repetir alertas anticipadas al Admin (1h y 15m)
SET @db := DATABASE();

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'appointments' AND COLUMN_NAME = 'admin_notified_1h') = 0,
    'ALTER TABLE appointments ADD COLUMN admin_notified_1h TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'appointments' AND COLUMN_NAME = 'admin_notified_15m') = 0,
    'ALTER TABLE appointments ADD COLUMN admin_notified_15m TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
