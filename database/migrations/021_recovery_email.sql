-- -----------------------------------------------------------------------------
-- Migración 021: Correo de recuperación en alta de estudios (onboarding -> ID)
-- -----------------------------------------------------------------------------
ALTER TABLE onboarding_registrations
    ADD COLUMN owner_recovery_email VARCHAR(160) NULL AFTER owner_email;
