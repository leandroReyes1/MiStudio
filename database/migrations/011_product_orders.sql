-- Migración 011: Carrito de compras y pedidos de productos para recoger en sucursal.
-- Preparado para integrar pagos en línea (Mercado Pago) en una futura actualización.

CREATE TABLE IF NOT EXISTS product_orders (
    id              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id       INT UNSIGNED      NOT NULL,
    client_id       INT UNSIGNED      NULL,
    order_code      VARCHAR(24)       NOT NULL,
    client_name     VARCHAR(120)      NOT NULL,
    client_phone    VARCHAR(20)       NOT NULL,
    notes           VARCHAR(500)      NULL,
    total_amount    DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
    pickup_method   ENUM('branch_pickup') NOT NULL DEFAULT 'branch_pickup',
    payment_method  ENUM('pay_at_branch', 'mercado_pago') NOT NULL DEFAULT 'pay_at_branch',
    payment_status  ENUM('pending', 'paid', 'refunded') NOT NULL DEFAULT 'pending',
    status          ENUM('pending', 'ready', 'delivered', 'cancelled') NOT NULL DEFAULT 'pending',
    created_at      TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_tenant_id (tenant_id, id),
    UNIQUE KEY uq_orders_tenant_code (tenant_id, order_code),
    KEY idx_orders_tenant_status (tenant_id, status, created_at),
    KEY idx_orders_tenant_client (tenant_id, client_id, created_at),
    CONSTRAINT fk_orders_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_orders_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_orders_total CHECK (total_amount >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_order_items (
    id            INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id     INT UNSIGNED      NOT NULL,
    order_id      INT UNSIGNED      NOT NULL,
    product_id    INT UNSIGNED      NULL,
    product_name  VARCHAR(140)      NOT NULL,
    unit_price    DECIMAL(10,2)     NOT NULL,
    quantity      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    line_total    DECIMAL(10,2)     NOT NULL,

    PRIMARY KEY (id),
    KEY idx_order_items_order (tenant_id, order_id),
    KEY idx_order_items_product (tenant_id, product_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (tenant_id, order_id)
        REFERENCES product_orders (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_order_items_qty CHECK (quantity >= 1),
    CONSTRAINT chk_order_items_price CHECK (unit_price >= 0 AND line_total >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
