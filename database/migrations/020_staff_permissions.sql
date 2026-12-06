-- ============================================================================
-- Migración 020: Permisos granulares por cuenta Staff (JSON)
--   Permite al admin definir exactamente a qué módulos tiene acceso cada staff.
-- ============================================================================

ALTER TABLE staff
    ADD COLUMN auth_permissions JSON NULL AFTER auth_active;
