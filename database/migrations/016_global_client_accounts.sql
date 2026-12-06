-- ============================================================================
-- Migración 016: Cuenta Global de Clientes MiStudio (1 cuenta para todos los negocios)
-- Preserva el aislamiento total de fichas locales (citas, chat, notas técnicas) por tenant_id.
-- ============================================================================

CREATE TABLE IF NOT EXISTS global_users (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name             VARCHAR(120) NOT NULL,
    phone            VARCHAR(20)  NOT NULL,
    email            VARCHAR(160) NULL,
    password_hash    VARCHAR(255) NULL,
    google_id        VARCHAR(120) NULL,
    external_user_id VARCHAR(120) NULL,
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_global_users_email (email),
    UNIQUE KEY uq_global_users_phone (phone),
    UNIQUE KEY uq_global_users_google (google_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE clients
    ADD COLUMN global_user_id INT UNSIGNED NULL AFTER tenant_id,
    ADD UNIQUE KEY uq_clients_tenant_global (tenant_id, global_user_id),
    ADD CONSTRAINT fk_clients_global_user FOREIGN KEY (global_user_id)
        REFERENCES global_users (id) ON DELETE SET NULL ON UPDATE CASCADE;

-- Migrar cuentas ya existentes con contraseña o Google hacia global_users
INSERT IGNORE INTO global_users (name, phone, email, password_hash, google_id)
SELECT name, phone, email, password_hash, google_id
FROM clients
WHERE password_hash IS NOT NULL OR google_id IS NOT NULL;

UPDATE clients c
INNER JOIN global_users g
    ON (c.email IS NOT NULL AND g.email = c.email)
    OR (c.google_id IS NOT NULL AND g.google_id = c.google_id)
    OR g.phone = c.phone
SET c.global_user_id = g.id
WHERE c.global_user_id IS NULL
  AND (c.password_hash IS NOT NULL OR c.google_id IS NOT NULL);
