-- ============================================================================
-- MiStudio · Migración: Estado payment_status = 'rejected' en borradores
-- ============================================================================
-- Permite marcar un borrador (`status = 'draft_unpaid'`) como rechazado por
-- Mercado Pago / banco para que el polling del portal muestre el aviso al
-- cliente sin crear jamás un pedido activo en el Panel Admin.
-- ============================================================================

ALTER TABLE product_orders
    MODIFY COLUMN status ENUM('draft_unpaid','pending','ready','delivered','cancelled') NOT NULL DEFAULT 'pending',
    MODIFY COLUMN payment_method ENUM('pay_at_branch','cash','mercado_pago') NOT NULL DEFAULT 'mercado_pago',
    MODIFY COLUMN payment_status ENUM('pending','cash_pending','paid','rejected','refunded') NOT NULL DEFAULT 'pending';
