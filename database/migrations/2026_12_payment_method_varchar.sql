-- =============================================================================
--  Migración MySQL 8.x: Ampliar payment_method a VARCHAR(50) en onboarding y pagos
--  (soporta card_one_time, mp_recurring_checkout, free_trial, spei, external_cash, etc.)
-- =============================================================================

ALTER TABLE onboarding_registrations MODIFY COLUMN payment_method VARCHAR(50) NULL;
ALTER TABLE payment_transactions MODIFY COLUMN payment_method VARCHAR(50) NULL;
