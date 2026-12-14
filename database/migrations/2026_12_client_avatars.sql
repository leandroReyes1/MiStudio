-- ============================================================================
-- Migración: Foto de perfil del cliente (clients.avatar_url y global_users.avatar_url)
-- Fecha: 2026-12-14
-- ============================================================================

SET @db := DATABASE();

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clients' AND COLUMN_NAME = 'avatar_url') = 0,
    'ALTER TABLE clients ADD COLUMN avatar_url VARCHAR(500) NULL AFTER email',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'global_users' AND COLUMN_NAME = 'avatar_url') = 0,
    'ALTER TABLE global_users ADD COLUMN avatar_url VARCHAR(500) NULL AFTER email',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
