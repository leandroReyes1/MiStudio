-- ============================================================================
-- Migración 014: Sesiones de llamada de voz WebRTC dentro de la app (Cliente <-> Admin)
-- ============================================================================

CREATE TABLE IF NOT EXISTS call_sessions (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id         INT UNSIGNED NOT NULL,
    client_id         INT UNSIGNED NOT NULL,
    caller_type       ENUM('client', 'admin') NOT NULL,
    status            ENUM('ringing', 'active', 'ended', 'rejected', 'missed') NOT NULL DEFAULT 'ringing',
    offer_sdp         MEDIUMTEXT   NULL,
    answer_sdp        MEDIUMTEXT   NULL,
    caller_candidates JSON         NULL,
    callee_candidates JSON         NULL,
    started_at        TIMESTAMP    NULL DEFAULT NULL,
    ended_at          TIMESTAMP    NULL DEFAULT NULL,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_call_tenant_status (tenant_id, status, id),
    KEY idx_call_tenant_client (tenant_id, client_id, status, id),
    CONSTRAINT fk_call_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_call_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
