-- =============================================================================
--  Migración 006 · Tema visual por defecto del portal (`light` | `dark`)
-- =============================================================================
USE citas_saas;

ALTER TABLE tenants
    ADD COLUMN theme_mode VARCHAR(10) NOT NULL DEFAULT 'light'
        COMMENT 'Tema por defecto del portal: light (claro) o dark (nocturno)'
        AFTER secondary_color;
