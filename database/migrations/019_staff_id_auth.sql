-- ============================================================================
-- Migración 019: Vinculación de personal (staff) con ID · Access & Identity
--   Solo almacena auth_user_id (sub/id entregado por ID), correo de acceso y estado.
--   NO guarda contraseñas en MiStudio.
-- ============================================================================

ALTER TABLE staff
    ADD COLUMN auth_user_id VARCHAR(120) NULL AFTER use_business_schedule,
    ADD COLUMN auth_email VARCHAR(160) NULL AFTER auth_user_id,
    ADD COLUMN auth_active TINYINT(1) NOT NULL DEFAULT 0 AFTER auth_email,
    ADD UNIQUE KEY uq_staff_auth_user (auth_user_id);
