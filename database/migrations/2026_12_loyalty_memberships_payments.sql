-- =============================================================================
-- Migración: Tarjetas de Lealtad, Membresías y Métodos de Pago Presenciales
-- =============================================================================

-- 1. Métodos de pago presenciales configurables por negocio en tenants
ALTER TABLE tenants
    ADD COLUMN accept_online_card TINYINT(1) NOT NULL DEFAULT 1 AFTER deposit_percent,
    ADD COLUMN accept_cash TINYINT(1) NOT NULL DEFAULT 0 AFTER accept_online_card,
    ADD COLUMN accept_transfer TINYINT(1) NOT NULL DEFAULT 0 AFTER accept_cash,
    ADD COLUMN transfer_bank VARCHAR(100) NULL DEFAULT NULL AFTER accept_transfer,
    ADD COLUMN transfer_clabe VARCHAR(64) NULL DEFAULT NULL AFTER transfer_bank,
    ADD COLUMN transfer_holder VARCHAR(120) NULL DEFAULT NULL AFTER transfer_clabe;

-- 2. Vinculación opcional de cita con membresía activa del cliente
ALTER TABLE appointments
    ADD COLUMN client_membership_id INT UNSIGNED NULL DEFAULT NULL AFTER service_id,
    ADD KEY idx_appt_client_membership (tenant_id, client_membership_id);

-- 3. Tarjetas de lealtad configuradas por el estudio
CREATE TABLE IF NOT EXISTS loyalty_cards (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id           INT UNSIGNED NOT NULL,
    service_id          INT UNSIGNED NOT NULL,
    title               VARCHAR(140) NOT NULL,
    stamps_required     INT UNSIGNED NOT NULL DEFAULT 5,
    reward_description  VARCHAR(200) NOT NULL,
    max_redemptions     INT UNSIGNED NULL DEFAULT NULL, -- NULL = sin límite
    validation_mode     ENUM('auto', 'manual') NOT NULL DEFAULT 'auto',
    stamp_icon_type     ENUM('check', 'preset', 'custom') NOT NULL DEFAULT 'check',
    stamp_icon_value    VARCHAR(255) NULL DEFAULT NULL, -- nombre de preset o URL de imagen
    is_active           TINYINT(1) NOT NULL DEFAULT 1,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_loyalty_cards_tenant (tenant_id, is_active),
    KEY idx_loyalty_cards_service (tenant_id, service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Progreso y QR permanente (sin caducidad) de cada cliente por tarjeta
CREATE TABLE IF NOT EXISTS client_loyalty_progress (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id           INT UNSIGNED NOT NULL,
    loyalty_card_id     INT UNSIGNED NOT NULL,
    client_id           INT UNSIGNED NOT NULL,
    qr_token            VARCHAR(64) NOT NULL,
    current_stamps      INT UNSIGNED NOT NULL DEFAULT 0,
    redemptions_count   INT UNSIGNED NOT NULL DEFAULT 0,
    ready_to_redeem     TINYINT(1) NOT NULL DEFAULT 0,
    completed_at        DATETIME NULL DEFAULT NULL,
    last_stamped_at     DATETIME NULL DEFAULT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_clp_card_client (tenant_id, loyalty_card_id, client_id),
    UNIQUE KEY uq_clp_qr_token (qr_token),
    KEY idx_clp_client (tenant_id, client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Historial de sellos y canjes (para mostrar fechas de cada servicio al escanear QR)
CREATE TABLE IF NOT EXISTS client_loyalty_events (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id           INT UNSIGNED NOT NULL,
    progress_id         INT UNSIGNED NOT NULL,
    loyalty_card_id     INT UNSIGNED NOT NULL,
    client_id           INT UNSIGNED NOT NULL,
    event_type          ENUM('stamp', 'redeem') NOT NULL,
    source              ENUM('auto', 'manual') NOT NULL DEFAULT 'manual',
    appointment_id      INT UNSIGNED NULL DEFAULT NULL,
    cycle_number        INT UNSIGNED NOT NULL DEFAULT 1,
    notes               VARCHAR(255) NULL DEFAULT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cle_auto_appt (tenant_id, loyalty_card_id, appointment_id),
    KEY idx_cle_progress (tenant_id, progress_id, cycle_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Catálogo de membresías del estudio
CREATE TABLE IF NOT EXISTS memberships (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id           INT UNSIGNED NOT NULL,
    service_id          INT UNSIGNED NOT NULL,
    name                VARCHAR(140) NOT NULL,
    description         VARCHAR(500) NULL DEFAULT NULL,
    sessions_count      INT UNSIGNED NOT NULL DEFAULT 4,
    price               DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    validity_days       INT UNSIGNED NOT NULL DEFAULT 30,
    is_active           TINYINT(1) NOT NULL DEFAULT 1,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_memberships_tenant (tenant_id, is_active),
    KEY idx_memberships_service (tenant_id, service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Membresías compradas por clientes
CREATE TABLE IF NOT EXISTS client_memberships (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id           INT UNSIGNED NOT NULL,
    membership_id       INT UNSIGNED NOT NULL,
    client_id           INT UNSIGNED NOT NULL,
    service_id          INT UNSIGNED NOT NULL,
    membership_name     VARCHAR(140) NOT NULL,
    sessions_total      INT UNSIGNED NOT NULL,
    sessions_used       INT UNSIGNED NOT NULL DEFAULT 0,
    price_paid          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_status      ENUM('pending', 'paid', 'cancelled') NOT NULL DEFAULT 'pending',
    mp_payment_id       VARCHAR(80) NULL DEFAULT NULL,
    starts_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at          DATETIME NOT NULL,
    status              ENUM('pending', 'active', 'exhausted', 'expired', 'cancelled') NOT NULL DEFAULT 'pending',
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cm_client (tenant_id, client_id, status),
    KEY idx_cm_service (tenant_id, client_id, service_id, status, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
