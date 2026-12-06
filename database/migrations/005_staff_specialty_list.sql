-- =============================================================================
--  Migración 005 · Ampliar `staff.specialty` para soportar múltiples
--                  especialidades en lista
-- =============================================================================
USE citas_saas;

ALTER TABLE staff
    MODIFY COLUMN specialty VARCHAR(500) NULL COMMENT 'Lista de especialidades separadas por salto de línea';
