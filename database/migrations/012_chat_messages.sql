-- ============================================================================
-- Migración 012: Chat directo entre el negocio (Admin) y el cliente (Portal)
-- ============================================================================

CREATE TABLE IF NOT EXISTS chat_messages (
    id          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED    NOT NULL,
    client_id   INT UNSIGNED    NOT NULL,
    sender_type ENUM('client', 'admin') NOT NULL,
    message     TEXT            NOT NULL,
    is_read     TINYINT(1)      NOT NULL DEFAULT 0,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_chat_thread (tenant_id, client_id, id),
    KEY idx_chat_unread (tenant_id, sender_type, is_read, client_id),
    CONSTRAINT fk_chat_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_chat_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
