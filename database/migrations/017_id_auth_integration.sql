-- ============================================================================
-- Migración 017: Integración MiStudio <-> ID (https://id.leanjr.tech)
--   - Agrega estado 'suspended' a tenants.subscription_status e índice en external_owner_id
--   - Hace opcionales password_hash / otp_* en onboarding_registrations (ID genera la contraseña temporal)
--   - Agrega accepted_terms_at y estado 'pending_payment' en onboarding_registrations
-- ============================================================================

ALTER TABLE tenants
    MODIFY COLUMN subscription_status ENUM('pending_verification', 'pending_payment', 'active', 'courtesy', 'past_due', 'suspended', 'cancelled') NOT NULL DEFAULT 'active',
    ADD KEY idx_tenants_external_owner (external_owner_id);

ALTER TABLE onboarding_registrations
    MODIFY COLUMN password_hash VARCHAR(255) NULL,
    MODIFY COLUMN otp_code_hash VARCHAR(255) NULL,
    MODIFY COLUMN otp_expires_at DATETIME NULL,
    ADD COLUMN accepted_terms_at DATETIME NULL AFTER owner_phone,
    MODIFY COLUMN status ENUM('pending_payment', 'otp_pending', 'otp_verified', 'payment_pending', 'paid', 'expired') NOT NULL DEFAULT 'pending_payment';
