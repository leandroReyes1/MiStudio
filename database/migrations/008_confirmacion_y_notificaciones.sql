-- =============================================================================
--  Migración 008 · Confirmación automática/manual de citas y sistema de
--                  notificaciones (confirmación + recordatorios 2h y 30min)
-- =============================================================================
USE citas_saas;

-- 1. Preferencia de confirmación en tenants (0 = manual por encargado, 1 = automática)
ALTER TABLE tenants
    ADD COLUMN auto_confirm_appointments TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1=Confirma citas públicas automáticamente, 0=Requiere confirmación manual del admin'
        AFTER enable_promotions;

-- 2. Bandeja de notificaciones de citas (confirmación, cancelación, recordatorio 2h y 30m)
CREATE TABLE IF NOT EXISTS client_notifications (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id       INT UNSIGNED NOT NULL,
    client_id       INT UNSIGNED NOT NULL,
    appointment_id  INT UNSIGNED NOT NULL,
    kind            ENUM('confirmed','cancelled','reminder_2h','reminder_30m') NOT NULL,
    title           VARCHAR(160) NOT NULL,
    body            VARCHAR(400) NOT NULL,
    is_read         TINYINT(1)   NOT NULL DEFAULT 0,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_notif_appt_kind (tenant_id, appointment_id, kind),
    KEY idx_notif_client (tenant_id, client_id, is_read, created_at),
    CONSTRAINT fk_notif_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notif_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notif_appt FOREIGN KEY (appointment_id)
        REFERENCES appointments (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
