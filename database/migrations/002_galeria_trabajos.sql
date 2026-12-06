-- =============================================================================
--  Migración 002 · Galería de trabajos por tenant (carrusel del portal)
-- =============================================================================
USE citas_saas;

CREATE TABLE IF NOT EXISTS tenant_gallery (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED      NOT NULL,
    image_url   VARCHAR(255)      NOT NULL,
    title       VARCHAR(120)      NULL COMMENT 'Título o descripción corta del trabajo',
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_tenant_gallery_tenant_id (tenant_id, id),
    KEY idx_tenant_gallery_tenant_order (tenant_id, sort_order, id),
    CONSTRAINT fk_tenant_gallery_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Muestra inicial de trabajos para el tenant 1 (Barbería Demo / Agenda)
INSERT INTO tenant_gallery (tenant_id, image_url, title, sort_order) VALUES
(1, 'https://images.unsplash.com/photo-1503951914875-452162b0f3f1?auto=format&fit=crop&w=800&q=80', 'Fade y perfilado de barba', 1),
(1, 'https://images.unsplash.com/photo-1599351431202-1e0f0137899a?auto=format&fit=crop&w=800&q=80', 'Corte clásico con tijera', 2),
(1, 'https://images.unsplash.com/photo-1621605815971-fbc98d665033?auto=format&fit=crop&w=800&q=80', 'Afeitado tradicional con toalla caliente', 3),
(1, 'https://images.unsplash.com/photo-1517832606589-715786a51d93?auto=format&fit=crop&w=800&q=80', 'Diseño y acabado en navaja', 4);
