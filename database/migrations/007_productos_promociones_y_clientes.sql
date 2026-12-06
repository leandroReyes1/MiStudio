-- =============================================================================
--  Migración 007 · Módulos opcionales (Productos y Promociones) y cuentas
--                  de clientes (Invitado / Sesión con correo o Google)
-- =============================================================================
USE citas_saas;

-- 1. Switches de módulos en tenants
ALTER TABLE tenants
    ADD COLUMN enable_products   TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1=habilita sección y menú de Productos' AFTER theme_mode,
    ADD COLUMN enable_promotions TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1=habilita panel lateral de Promociones' AFTER enable_products;

-- 2. Catálogo de productos en venta por negocio
CREATE TABLE IF NOT EXISTS products (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED      NOT NULL,
    name        VARCHAR(120)      NOT NULL,
    description TEXT              NULL,
    price       DECIMAL(10,2)     NOT NULL,
    image_url   VARCHAR(500)      NULL,
    is_active   TINYINT(1)        NOT NULL DEFAULT 1,
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_products_tenant_id (tenant_id, id),
    KEY idx_products_tenant_active (tenant_id, is_active, sort_order, id),
    CONSTRAINT fk_products_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_products_price CHECK (price >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 3. Promociones / anuncios del propio estudio (foto, video subido o link YouTube/redes)
CREATE TABLE IF NOT EXISTS promotions (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED      NOT NULL,
    title       VARCHAR(140)      NULL,
    description VARCHAR(500)      NULL,
    media_type  ENUM('image','video','link') NOT NULL DEFAULT 'image',
    media_url   VARCHAR(500)      NOT NULL,
    link_url    VARCHAR(500)      NULL COMMENT 'Enlace externo opcional al hacer clic',
    is_active   TINYINT(1)        NOT NULL DEFAULT 1,
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_promotions_tenant_id (tenant_id, id),
    KEY idx_promotions_tenant_active (tenant_id, is_active, sort_order, id),
    CONSTRAINT fk_promotions_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 4. Cuenta opcional de cliente (si email/password_hash son NULL, es cliente invitado)
ALTER TABLE clients
    ADD COLUMN email         VARCHAR(160) NULL AFTER phone,
    ADD COLUMN password_hash VARCHAR(255) NULL AFTER email,
    ADD COLUMN google_id     VARCHAR(120) NULL AFTER password_hash,
    ADD UNIQUE KEY uq_clients_tenant_email (tenant_id, email),
    ADD UNIQUE KEY uq_clients_tenant_google (tenant_id, google_id);
