-- =============================================================================
-- Migración idempotente: Autenticación de clientes finales con Google (GIS)
-- Exclusiva para el portal público (*.mistudio.style).
-- NO afecta tablas, cuentas ni sesiones de ID · Access & Identity (Admin/Staff).
-- =============================================================================

-- 1) global_users: permitir phone NULL (para crear sesión Google antes de capturar WhatsApp),
--    ampliar email/name, asegurar avatar_url, google_sub y email_verified_at.
ALTER TABLE global_users
    MODIFY COLUMN name VARCHAR(150) NOT NULL,
    MODIFY COLUMN phone VARCHAR(20) NULL,
    MODIFY COLUMN email VARCHAR(190) NULL;

SET @col_gu_avatar := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_users' AND COLUMN_NAME = 'avatar_url'
);
SET @sql_gu_avatar := IF(
    @col_gu_avatar = 0,
    'ALTER TABLE global_users ADD COLUMN avatar_url TEXT NULL AFTER email',
    'ALTER TABLE global_users MODIFY COLUMN avatar_url TEXT NULL'
);
PREPARE stmt_gu_avatar FROM @sql_gu_avatar;
EXECUTE stmt_gu_avatar;
DEALLOCATE PREPARE stmt_gu_avatar;

SET @col_gu_ev := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_users' AND COLUMN_NAME = 'email_verified_at'
);
SET @sql_gu_ev := IF(
    @col_gu_ev = 0,
    'ALTER TABLE global_users ADD COLUMN email_verified_at DATETIME NULL AFTER email',
    'SELECT 1'
);
PREPARE stmt_gu_ev FROM @sql_gu_ev;
EXECUTE stmt_gu_ev;
DEALLOCATE PREPARE stmt_gu_ev;

SET @col_gu_gsub := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_users' AND COLUMN_NAME = 'google_sub'
);
SET @sql_gu_gsub := IF(
    @col_gu_gsub = 0,
    'ALTER TABLE global_users ADD COLUMN google_sub VARCHAR(64) NULL AFTER google_id',
    'SELECT 1'
);
PREPARE stmt_gu_gsub FROM @sql_gu_gsub;
EXECUTE stmt_gu_gsub;
DEALLOCATE PREPARE stmt_gu_gsub;

UPDATE global_users
SET google_sub = LEFT(google_id, 64)
WHERE (google_sub IS NULL OR google_sub = '')
  AND google_id IS NOT NULL
  AND google_id <> '';

SET @idx_gu_gsub := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_users' AND INDEX_NAME = 'uq_global_users_google_sub'
);
SET @sql_idx_gu_gsub := IF(
    @idx_gu_gsub = 0,
    'ALTER TABLE global_users ADD UNIQUE KEY uq_global_users_google_sub (google_sub)',
    'SELECT 1'
);
PREPARE stmt_idx_gu_gsub FROM @sql_idx_gu_gsub;
EXECUTE stmt_idx_gu_gsub;
DEALLOCATE PREPARE stmt_idx_gu_gsub;

-- 2) clients: permitir phone NULL para clientes Google recién creados antes de guardar WhatsApp,
--    ampliar email/name, asegurar avatar_url, google_sub y email_verified_at.
ALTER TABLE clients
    MODIFY COLUMN name VARCHAR(150) NOT NULL,
    MODIFY COLUMN phone VARCHAR(20) NULL,
    MODIFY COLUMN email VARCHAR(190) NULL;

SET @col_cl_avatar := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'avatar_url'
);
SET @sql_cl_avatar := IF(
    @col_cl_avatar = 0,
    'ALTER TABLE clients ADD COLUMN avatar_url TEXT NULL AFTER email',
    'ALTER TABLE clients MODIFY COLUMN avatar_url TEXT NULL'
);
PREPARE stmt_cl_avatar FROM @sql_cl_avatar;
EXECUTE stmt_cl_avatar;
DEALLOCATE PREPARE stmt_cl_avatar;

SET @col_cl_ev := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'email_verified_at'
);
SET @sql_cl_ev := IF(
    @col_cl_ev = 0,
    'ALTER TABLE clients ADD COLUMN email_verified_at DATETIME NULL AFTER email',
    'SELECT 1'
);
PREPARE stmt_cl_ev FROM @sql_cl_ev;
EXECUTE stmt_cl_ev;
DEALLOCATE PREPARE stmt_cl_ev;

SET @col_cl_gsub := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'google_sub'
);
SET @sql_cl_gsub := IF(
    @col_cl_gsub = 0,
    'ALTER TABLE clients ADD COLUMN google_sub VARCHAR(64) NULL AFTER google_id',
    'SELECT 1'
);
PREPARE stmt_cl_gsub FROM @sql_cl_gsub;
EXECUTE stmt_cl_gsub;
DEALLOCATE PREPARE stmt_cl_gsub;

UPDATE clients
SET google_sub = LEFT(google_id, 64)
WHERE (google_sub IS NULL OR google_sub = '')
  AND google_id IS NOT NULL
  AND google_id <> '';

SET @idx_cl_gsub := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clients' AND INDEX_NAME = 'uq_clients_tenant_google_sub'
);
SET @sql_idx_cl_gsub := IF(
    @idx_cl_gsub = 0,
    'ALTER TABLE clients ADD UNIQUE KEY uq_clients_tenant_google_sub (tenant_id, google_sub)',
    'SELECT 1'
);
PREPARE stmt_idx_cl_gsub FROM @sql_idx_cl_gsub;
EXECUTE stmt_idx_cl_gsub;
DEALLOCATE PREPARE stmt_idx_cl_gsub;
