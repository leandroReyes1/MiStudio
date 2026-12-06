-- =============================================================================
--  Migración 004 · Teléfono/WhatsApp y redes sociales opcionales por miembro
--                  del equipo (`staff`)
-- =============================================================================
USE citas_saas;

ALTER TABLE staff
    ADD COLUMN phone         VARCHAR(30)  NULL COMMENT 'Teléfono / WhatsApp opcional (solo dígitos con lada)' AFTER avatar_url,
    ADD COLUMN instagram_url VARCHAR(255) NULL AFTER phone,
    ADD COLUMN facebook_url  VARCHAR(255) NULL AFTER instagram_url,
    ADD COLUMN tiktok_url    VARCHAR(255) NULL AFTER facebook_url,
    ADD COLUMN x_url         VARCHAR(255) NULL AFTER tiktok_url,
    ADD COLUMN threads_url   VARCHAR(255) NULL AFTER x_url;
