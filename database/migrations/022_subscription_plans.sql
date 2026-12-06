-- -----------------------------------------------------------------------------
-- Migración 022: Plan comercial MiStudio Plus (1 mes, 3 meses, 12 meses)
--   - Tabla dinámica `subscription_plans` con ID y checkout de Mercado Pago
--   - `onboarding_registrations.plan_slug`
--   - `tenants.subscription_expires_at`
-- -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS subscription_plans (
    id                    INT UNSIGNED          NOT NULL AUTO_INCREMENT,
    slug                  VARCHAR(64)           NOT NULL,
    name                  VARCHAR(120)          NOT NULL,
    billing_label         VARCHAR(60)           NOT NULL,
    frequency             TINYINT UNSIGNED      NOT NULL DEFAULT 1,
    frequency_type        ENUM('days','months') NOT NULL DEFAULT 'months',
    transaction_amount    DECIMAL(10,2)         NOT NULL,
    currency_id           CHAR(3)               NOT NULL DEFAULT 'MXN',
    mercado_pago_plan_id  VARCHAR(100)          NULL,
    init_point            VARCHAR(500)          NULL,
    is_active             TINYINT(1)            NOT NULL DEFAULT 1,
    sort_order            TINYINT UNSIGNED      NOT NULL DEFAULT 0,
    created_at            TIMESTAMP             NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP             NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_subscription_plans_slug (slug),
    KEY idx_subscription_plans_active (is_active, sort_order)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO subscription_plans (slug, name, billing_label, frequency, frequency_type, transaction_amount, currency_id, sort_order)
VALUES
    ('mistudio-plus-1m',  'MiStudio Plus - Mensual',    '1 Mes',   1,  'months', 10.00, 'MXN', 1),
    ('mistudio-plus-3m',  'MiStudio Plus - Trimestral', '3 Meses', 3,  'months', 15.00, 'MXN', 2),
    ('mistudio-plus-12m', 'MiStudio Plus - Anual',      '1 Año',   12, 'months', 20.00, 'MXN', 3)
ON DUPLICATE KEY UPDATE
    name               = VALUES(name),
    billing_label      = VALUES(billing_label),
    frequency          = VALUES(frequency),
    frequency_type     = VALUES(frequency_type),
    transaction_amount = VALUES(transaction_amount),
    currency_id        = VALUES(currency_id),
    sort_order         = VALUES(sort_order),
    is_active          = 1;

ALTER TABLE onboarding_registrations
    ADD COLUMN plan_slug VARCHAR(64) NOT NULL DEFAULT 'mistudio-plus-1m' AFTER slug;

ALTER TABLE tenants
    ADD COLUMN subscription_expires_at DATETIME NULL AFTER subscription_renews_at;
