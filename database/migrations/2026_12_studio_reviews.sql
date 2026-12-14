-- ============================================================================
-- Migración: Comentarios y Calificación con Estrellas por Estudio
-- Fecha: 2026-12-14
-- ============================================================================

CREATE TABLE IF NOT EXISTS studio_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    appointment_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    owner_reply TEXT NULL,
    replied_at DATETIME NULL,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reviews_tenant_appt (tenant_id, appointment_id),
    KEY idx_reviews_tenant_visible (tenant_id, is_visible, created_at),
    KEY idx_reviews_tenant_client (tenant_id, client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bandera enable_reviews en tenants (activada por defecto = 1)
SET @db := DATABASE();
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'enable_reviews') = 0,
    'ALTER TABLE tenants ADD COLUMN enable_reviews TINYINT(1) NOT NULL DEFAULT 1 AFTER enable_promotions',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
