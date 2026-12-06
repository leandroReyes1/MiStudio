-- ============================================================================
-- Migración 018: Recuperación de contraseña para cuentas globales de clientes
-- ============================================================================

ALTER TABLE global_users
    ADD COLUMN password_reset_code_hash VARCHAR(255) NULL AFTER external_user_id,
    ADD COLUMN password_reset_expires_at DATETIME NULL AFTER password_reset_code_hash;
