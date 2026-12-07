-- =============================================================================
--  Migración MySQL 8.x: Direcciones guardadas de clientes ("Mis direcciones")
--  Uso en VPS: mysql -u mistudio_user -p mistudio < database/migrations/2026_12_client_addresses.sql
-- =============================================================================

CREATE TABLE IF NOT EXISTS client_addresses (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    global_user_id  INT UNSIGNED NULL,
    tenant_id       INT UNSIGNED NOT NULL,
    client_id       INT UNSIGNED NOT NULL,
    label           VARCHAR(60)  NULL COMMENT 'Etiqueta corta ej. Casa, Trabajo',
    property_type   ENUM('casa', 'departamento', 'residencia', 'oficina') NOT NULL DEFAULT 'casa',
    street          VARCHAR(160) NOT NULL,
    ext_number      VARCHAR(30)  NOT NULL,
    int_number      VARCHAR(30)  NULL,
    neighborhood    VARCHAR(120) NOT NULL,
    cross_streets   VARCHAR(200) NULL,
    city            VARCHAR(120) NOT NULL,
    state           VARCHAR(120) NOT NULL,
    postal_code     VARCHAR(10)  NOT NULL,
    is_default      TINYINT(1)   NOT NULL DEFAULT 0,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_client_addresses_global (global_user_id, is_default, id),
    KEY idx_client_addresses_client (tenant_id, client_id, is_default, id),
    CONSTRAINT fk_client_addresses_global FOREIGN KEY (global_user_id)
        REFERENCES global_users (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_client_addresses_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_client_addresses_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
