-- =============================================================================
-- Migración: Modo de horarios (Libre vs Fijo por hora) + Método de pago manual en citas
-- =============================================================================

ALTER TABLE tenants
    ADD COLUMN schedule_slot_mode VARCHAR(16) NOT NULL DEFAULT 'free' AFTER auto_confirm_appointments;

ALTER TABLE appointments
    ADD COLUMN payment_method VARCHAR(32) NULL DEFAULT NULL AFTER payment_status;
