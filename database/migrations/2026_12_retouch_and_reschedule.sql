-- =============================================================================
-- Migración: Sistema de Retoques (Touch-up) + Reagendado de citas
-- =============================================================================

-- 1. Configuración de retoques por estudio en tenants
ALTER TABLE tenants
    ADD COLUMN enable_retouch TINYINT(1) NOT NULL DEFAULT 0 AFTER enable_promotions,
    ADD COLUMN retouch_payment_days_before INT UNSIGNED NOT NULL DEFAULT 1 AFTER enable_retouch;

-- 2. Precio de retoque por servicio (opcional)
ALTER TABLE services
    ADD COLUMN retouch_price DECIMAL(10,2) NULL DEFAULT NULL AFTER price;

-- 3. Bandera de retoque y fecha límite de pago en appointments
ALTER TABLE appointments
    ADD COLUMN is_retouch TINYINT(1) NOT NULL DEFAULT 0 AFTER service_id,
    ADD COLUMN payment_due_at DATETIME NULL DEFAULT NULL AFTER deposit_amount;

-- 4. Permitir nuevos tipos de notificación (retouch_payment_due, rescheduled, etc.)
ALTER TABLE client_notifications
    MODIFY COLUMN kind VARCHAR(40) NOT NULL;
