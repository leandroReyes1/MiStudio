-- ============================================================================
-- Migración 015: Onboarding B2B, Suscripciones, OAuth Marketplace Mercado Pago,
--                Modal de Bienvenida único (has_seen_welcome) y Cobros en línea
-- ============================================================================

ALTER TABLE tenants
    ADD COLUMN owner_name VARCHAR(120) NULL AFTER slug,
    ADD COLUMN owner_email VARCHAR(160) NULL AFTER owner_name,
    ADD COLUMN owner_phone VARCHAR(30) NULL AFTER owner_email,
    ADD COLUMN external_owner_id VARCHAR(120) NULL AFTER owner_phone,
    ADD COLUMN subscription_status ENUM('pending_verification', 'pending_payment', 'active', 'courtesy', 'past_due', 'cancelled') NOT NULL DEFAULT 'active' AFTER external_owner_id,
    ADD COLUMN subscription_plan VARCHAR(50) NOT NULL DEFAULT 'pro' AFTER subscription_status,
    ADD COLUMN subscription_renews_at DATETIME NULL AFTER subscription_plan,
    ADD COLUMN is_courtesy TINYINT(1) NOT NULL DEFAULT 0 AFTER subscription_renews_at,
    ADD COLUMN has_seen_welcome TINYINT(1) NOT NULL DEFAULT 0 AFTER is_courtesy,
    ADD COLUMN mp_user_id VARCHAR(64) NULL AFTER has_seen_welcome,
    ADD COLUMN mp_public_key VARCHAR(160) NULL AFTER mp_user_id,
    ADD COLUMN mp_access_token_enc TEXT NULL AFTER mp_public_key,
    ADD COLUMN mp_refresh_token_enc TEXT NULL AFTER mp_access_token_enc,
    ADD COLUMN mp_token_expires_at DATETIME NULL AFTER mp_refresh_token_enc,
    ADD COLUMN mp_connected_at DATETIME NULL AFTER mp_token_expires_at,
    ADD COLUMN deposit_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER mp_connected_at,
    ADD COLUMN deposit_percent TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER deposit_enabled;

ALTER TABLE appointments
    ADD COLUMN client_email VARCHAR(160) NULL AFTER client_notes,
    ADD COLUMN payment_status ENUM('unpaid', 'pending', 'paid', 'refunded') NOT NULL DEFAULT 'unpaid' AFTER client_email,
    ADD COLUMN deposit_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER payment_status,
    ADD COLUMN mp_payment_id VARCHAR(100) NULL AFTER deposit_amount;

ALTER TABLE product_orders
    ADD COLUMN client_email VARCHAR(160) NULL AFTER client_phone,
    ADD COLUMN mp_payment_id VARCHAR(100) NULL AFTER payment_status;

CREATE TABLE IF NOT EXISTS onboarding_registrations (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_name         VARCHAR(120) NOT NULL,
    slug                  VARCHAR(63)  NOT NULL,
    owner_name            VARCHAR(120) NOT NULL,
    owner_email           VARCHAR(160) NOT NULL,
    owner_phone           VARCHAR(30)  NOT NULL,
    password_hash         VARCHAR(255) NOT NULL,
    external_user_id      VARCHAR(120) NULL,
    otp_code_hash         VARCHAR(255) NOT NULL,
    otp_channel           ENUM('email', 'sms', 'whatsapp') NOT NULL DEFAULT 'email',
    otp_expires_at        DATETIME     NOT NULL,
    otp_verified_at       DATETIME     NULL,
    tenant_id             INT UNSIGNED NULL,
    payment_method        ENUM('card_subscription', 'spei') NULL,
    mp_preapproval_id     VARCHAR(100) NULL,
    mp_payment_id         VARCHAR(100) NULL,
    spei_clabe            VARCHAR(64)  NULL,
    spei_bank             VARCHAR(80)  NULL,
    spei_reference        VARCHAR(120) NULL,
    spei_ticket_url       VARCHAR(500) NULL,
    amount                DECIMAL(10,2) NOT NULL DEFAULT 299.00,
    status                ENUM('otp_pending', 'otp_verified', 'payment_pending', 'paid', 'expired') NOT NULL DEFAULT 'otp_pending',
    welcome_email_sent_at DATETIME     NULL,
    created_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_onb_email (owner_email),
    KEY idx_onb_slug (slug),
    KEY idx_onb_mp_payment (mp_payment_id),
    KEY idx_onb_mp_preapproval (mp_preapproval_id),
    CONSTRAINT fk_onb_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_transactions (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id         INT UNSIGNED NULL,
    kind              ENUM('subscription', 'appointment_deposit', 'product_order') NOT NULL,
    reference_id      INT UNSIGNED NOT NULL,
    mp_payment_id     VARCHAR(100) NULL,
    mp_preapproval_id VARCHAR(100) NULL,
    payment_method    VARCHAR(50)  NULL,
    amount            DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    marketplace_fee   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    currency          VARCHAR(6)   NOT NULL DEFAULT 'MXN',
    status            VARCHAR(40)  NOT NULL DEFAULT 'pending',
    raw_payload       MEDIUMTEXT   NULL,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pay_tenant_kind (tenant_id, kind, reference_id),
    KEY idx_pay_mp_payment (mp_payment_id),
    KEY idx_pay_mp_preapproval (mp_preapproval_id),
    CONSTRAINT fk_pay_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
