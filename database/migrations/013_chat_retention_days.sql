-- ============================================================================
-- Migración 013: Vigencia configurable de mensajes temporales del chat
-- Valores permitidos: 3, 7 (defecto), 15 o 30 días.
-- ============================================================================

ALTER TABLE tenants
    ADD COLUMN chat_retention_days TINYINT UNSIGNED NOT NULL DEFAULT 7
        COMMENT 'Días antes de eliminar automáticamente mensajes del chat (3, 7, 15 o 30)'
        AFTER auto_confirm_appointments,
    ADD CONSTRAINT chk_tenants_chat_retention CHECK (chat_retention_days IN (3, 7, 15, 30));

ALTER TABLE chat_messages
    ADD KEY idx_chat_created (tenant_id, created_at);
