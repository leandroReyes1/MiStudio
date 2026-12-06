-- =============================================================================
--  Migración 001 · Redes sociales y link de mapa en `tenants`
--  Para bases creadas con una versión anterior de schema.sql.
--  Solo AGREGA columnas (no borra datos). Ejecutar una sola vez.
-- =============================================================================
USE citas_saas;

ALTER TABLE tenants
    ADD COLUMN maps_url     VARCHAR(255) NULL COMMENT 'Link de Google Maps / Waze' AFTER address,
    ADD COLUMN facebook_url VARCHAR(255) NULL AFTER instagram_url,
    ADD COLUMN tiktok_url   VARCHAR(255) NULL AFTER facebook_url,
    ADD COLUMN x_url        VARCHAR(255) NULL AFTER tiktok_url,
    ADD COLUMN threads_url  VARCHAR(255) NULL AFTER x_url;
