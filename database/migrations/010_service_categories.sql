-- Migración 010: Tabla de categorías de servicios por negocio (service_categories).
-- Permite crear y administrar categorías antes de asignarles servicios.

CREATE TABLE IF NOT EXISTS service_categories (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id  INT UNSIGNED NOT NULL,
    name       VARCHAR(80)  NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_service_cat_tenant_name (tenant_id, name),
    CONSTRAINT fk_service_cat_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT IGNORE INTO service_categories (tenant_id, name)
SELECT DISTINCT tenant_id, TRIM(category)
  FROM services
 WHERE category IS NOT NULL AND TRIM(category) <> '';
