-- =============================================================================
--  Migración MySQL 8.x:
--   1. Código OTP por correo para desvincular Mercado Pago de forma segura
--   2. Métodos de pago registrados del dueño en "Mi cuenta"
-- =============================================================================

SET @db = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'mp_disconnect_otp_hash') = 0,
    'ALTER TABLE tenants ADD COLUMN mp_disconnect_otp_hash VARCHAR(255) NULL AFTER mp_connected_at',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'mp_disconnect_otp_expires_at') = 0,
    'ALTER TABLE tenants ADD COLUMN mp_disconnect_otp_expires_at DATETIME NULL AFTER mp_disconnect_otp_hash',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS tenant_payment_methods (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    method_type VARCHAR(40) NOT NULL DEFAULT 'card',
    label VARCHAR(120) NOT NULL,
    account_hint VARCHAR(120) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_tpm_tenant (tenant_id),
    CONSTRAINT fk_tpm_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
