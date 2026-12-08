-- =============================================================================
--  MiStudio · Esquema limpio de PRODUCCION (sin datos de prueba)
--  Uso: mysql -u mistudio_user -p mistudio < database/schema_production.sql
-- =============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET time_zone = '-06:00';

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS payment_transactions;
DROP TABLE IF EXISTS onboarding_registrations;
DROP TABLE IF EXISTS call_sessions;
DROP TABLE IF EXISTS chat_messages;
DROP TABLE IF EXISTS client_notifications;
DROP TABLE IF EXISTS product_order_items;
DROP TABLE IF EXISTS product_orders;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS service_categories;
DROP TABLE IF EXISTS promotions;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS tenant_gallery;
DROP TABLE IF EXISTS tenant_schedules;
DROP TABLE IF EXISTS clients;
DROP TABLE IF EXISTS global_users;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS staff_schedules;
DROP TABLE IF EXISTS staff;
DROP TABLE IF EXISTS tenants;
SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- 1. tenants · Negocios (raíz del aislamiento)
-- -----------------------------------------------------------------------------
-- Agnóstica al giro: la identidad visual y la terminología las define cada
-- negocio desde su Panel Admin (no hay categorías de negocio en el código).
CREATE TABLE tenants (
    id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    name             VARCHAR(120)  NOT NULL,
    slug             VARCHAR(63)   NOT NULL COMMENT 'Subdominio o ruta pública: /s/{slug}',
    owner_name       VARCHAR(120)  NULL,
    owner_email      VARCHAR(160)  NULL,
    owner_phone      VARCHAR(30)   NULL,
    external_owner_id VARCHAR(120) NULL,
    subscription_status ENUM('pending_verification', 'pending_payment', 'active', 'courtesy', 'past_due', 'suspended', 'cancelled') NOT NULL DEFAULT 'active',
    subscription_plan VARCHAR(64)  NOT NULL DEFAULT 'mistudio-plus-1m',
    subscription_renews_at DATETIME NULL,
    subscription_expires_at DATETIME NULL,
    trial_reminder_sent_at  DATETIME NULL,
    is_courtesy      TINYINT(1)    NOT NULL DEFAULT 0,
    has_seen_welcome TINYINT(1)    NOT NULL DEFAULT 0,
    mp_user_id       VARCHAR(64)   NULL,
    mp_public_key    VARCHAR(160)  NULL,
    mp_access_token_enc TEXT       NULL,
    mp_refresh_token_enc TEXT      NULL,
    mp_token_expires_at DATETIME   NULL,
    mp_connected_at  DATETIME      NULL,
    deposit_enabled  TINYINT(1)    NOT NULL DEFAULT 0,
    deposit_percent  TINYINT UNSIGNED NOT NULL DEFAULT 50,
    tagline          VARCHAR(160)  NULL     COMMENT 'Subtítulo del portal público',
    staff_label      VARCHAR(50)   NOT NULL DEFAULT 'Especialista' COMMENT 'Cómo se llama al equipo: Especialista, Profesional, Terapeuta, Estilista...',
    address          VARCHAR(255)  NULL,
    maps_url         VARCHAR(255)  NULL     COMMENT 'Link de Google Maps / Waze',
    primary_color    VARCHAR(7)    NOT NULL DEFAULT '#111827' COMMENT 'Botones y acentos',
    secondary_color  VARCHAR(7)    NOT NULL DEFAULT '#F3F4F6' COMMENT 'Fondos y tarjetas secundarias',
    theme_mode       VARCHAR(10)   NOT NULL DEFAULT 'light'   COMMENT 'Tema por defecto del portal: light o dark',
    enable_products           TINYINT(1)   NOT NULL DEFAULT 0         COMMENT '1=habilita sección y menú de Productos',
    products_pickup_enabled   TINYINT(1)   NOT NULL DEFAULT 1         COMMENT '1=permite recoger productos en sucursal',
    products_delivery_enabled TINYINT(1)   NOT NULL DEFAULT 0         COMMENT '1=permite entrega a domicilio de productos',
    enable_promotions         TINYINT(1)   NOT NULL DEFAULT 0         COMMENT '1=habilita panel lateral de Promociones',
    auto_confirm_appointments TINYINT(1)   NOT NULL DEFAULT 0         COMMENT '1=Confirma citas públicas automáticamente, 0=Manual',
    chat_retention_days       TINYINT UNSIGNED NOT NULL DEFAULT 7     COMMENT 'Días antes de eliminar automáticamente mensajes del chat (3, 7, 15 o 30)',
    logo_url                  VARCHAR(255) NULL,
    booking_notice   TEXT          NULL     COMMENT 'Políticas visibles antes de confirmar',
    whatsapp_number  VARCHAR(30)   NULL     COMMENT 'Solo dígitos con lada (wa.me)',
    instagram_url    VARCHAR(255)  NULL,
    facebook_url     VARCHAR(255)  NULL,
    tiktok_url       VARCHAR(255)  NULL,
    x_url            VARCHAR(255)  NULL,
    threads_url      VARCHAR(255)  NULL,
    closed_until     DATETIME      NULL     COMMENT 'Cerrado temporalmente hasta esta fecha/hora',
    closure_reason   VARCHAR(255)  NULL     COMMENT 'Motivo opcional del cierre temporal',
    created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_tenants_slug (slug),
    KEY idx_tenants_external_owner (external_owner_id),
    CONSTRAINT chk_tenants_slug            CHECK (slug REGEXP '^[a-z0-9][a-z0-9-]*$'),
    CONSTRAINT chk_tenants_primary_color   CHECK (primary_color   REGEXP '^#[0-9A-Fa-f]{6}$'),
    CONSTRAINT chk_tenants_secondary_color CHECK (secondary_color REGEXP '^#[0-9A-Fa-f]{6}$'),
    CONSTRAINT chk_tenants_chat_retention  CHECK (chat_retention_days IN (3, 7, 15, 30))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. staff · Equipo de profesionales
-- -----------------------------------------------------------------------------
CREATE TABLE staff (
    id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    tenant_id        INT UNSIGNED  NOT NULL,
    name             VARCHAR(120)  NOT NULL,
    specialty             VARCHAR(500)  NULL COMMENT 'Lista de especialidades separadas por salto de línea',
    avatar_url            VARCHAR(500)  NULL,
    phone                 VARCHAR(30)   NULL COMMENT 'Teléfono / WhatsApp opcional (solo dígitos con lada)',
    instagram_url         VARCHAR(255)  NULL,
    facebook_url          VARCHAR(255)  NULL,
    tiktok_url            VARCHAR(255)  NULL,
    x_url                 VARCHAR(255)  NULL,
    threads_url           VARCHAR(255)  NULL,
    commission_rate       DECIMAL(5,2)  NOT NULL DEFAULT 0.00 COMMENT 'Porcentaje 0-100',
    is_active             TINYINT(1)    NOT NULL DEFAULT 1,
    use_business_schedule TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1=Horario completo del negocio, 0=Horario personalizado',
    auth_user_id          VARCHAR(120)  NULL     COMMENT 'user.id (sub) entregado por ID · Access & Identity',
    auth_email            VARCHAR(160)  NULL     COMMENT 'Correo de acceso del miembro en ID',
    auth_active           TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1=Cuenta staff activa en ID, 0=Sin acceso o suspendida',
    auth_permissions      JSON          NULL     COMMENT 'Lista de módulos permitidos al staff (agenda, clients, orders, etc.)',
    created_at            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_staff_tenant_id (tenant_id, id),
    UNIQUE KEY uq_staff_auth_user (auth_user_id),
    KEY idx_staff_tenant_active (tenant_id, is_active, name),
    CONSTRAINT fk_staff_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_staff_commission CHECK (commission_rate BETWEEN 0 AND 100)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. staff_schedules · Horario laboral semanal (un turno por día + descanso)
-- -----------------------------------------------------------------------------
CREATE TABLE staff_schedules (
    id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    tenant_id    INT UNSIGNED     NOT NULL,
    staff_id     INT UNSIGNED     NOT NULL,
    day_of_week  TINYINT UNSIGNED NOT NULL COMMENT '0=Domingo, 1=Lunes ... 6=Sábado',
    start_time   TIME             NOT NULL,
    end_time     TIME             NOT NULL,
    break_start  TIME             NULL,
    break_end    TIME             NULL,

    PRIMARY KEY (id),
    UNIQUE KEY uq_schedule_staff_day (tenant_id, staff_id, day_of_week),
    KEY idx_schedule_tenant_day (tenant_id, day_of_week),
    CONSTRAINT fk_schedule_staff FOREIGN KEY (tenant_id, staff_id)
        REFERENCES staff (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_schedule_day   CHECK (day_of_week BETWEEN 0 AND 6),
    CONSTRAINT chk_schedule_range CHECK (end_time > start_time),
    CONSTRAINT chk_schedule_break CHECK (
        (break_start IS NULL AND break_end IS NULL)
        OR (break_start IS NOT NULL AND break_end IS NOT NULL
            AND break_end > break_start
            AND break_start >= start_time
            AND break_end <= end_time)
    )
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. services · Catálogo de servicios
-- -----------------------------------------------------------------------------
CREATE TABLE services (
    id                INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id         INT UNSIGNED      NOT NULL,
    category          VARCHAR(80)       NOT NULL DEFAULT 'General',
    name              VARCHAR(120)      NOT NULL,
    description       TEXT              NULL,
    price             DECIMAL(10,2)     NOT NULL,
    duration_minutes  SMALLINT UNSIGNED NOT NULL,
    buffer_minutes    SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Limpieza/preparación posterior',
    is_active         TINYINT(1)        NOT NULL DEFAULT 1,
    created_at        TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_services_tenant_id (tenant_id, id),
    KEY idx_services_tenant_active (tenant_id, is_active, category, name),
    CONSTRAINT fk_services_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_services_price    CHECK (price >= 0),
    CONSTRAINT chk_services_duration CHECK (duration_minutes BETWEEN 5 AND 720),
    CONSTRAINT chk_services_buffer   CHECK (buffer_minutes <= 240)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4b. global_users · Identidad global de clientes (1 cuenta en toda la plataforma)
-- -----------------------------------------------------------------------------
CREATE TABLE global_users (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name             VARCHAR(120) NOT NULL,
    phone            VARCHAR(20)  NOT NULL,
    email            VARCHAR(160) NULL,
    password_hash    VARCHAR(255) NULL,
    google_id                 VARCHAR(120) NULL,
    external_user_id          VARCHAR(120) NULL,
    password_reset_code_hash  VARCHAR(255) NULL,
    password_reset_expires_at DATETIME     NULL,
    created_at                TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_global_users_email (email),
    UNIQUE KEY uq_global_users_phone (phone),
    UNIQUE KEY uq_global_users_google (google_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. clients · Directorio y ficha técnica (un cliente por teléfono y tenant)
-- -----------------------------------------------------------------------------
CREATE TABLE clients (
    id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id        INT UNSIGNED      NOT NULL,
    global_user_id   INT UNSIGNED      NULL COMMENT 'Cuenta global compartida entre negocios de MiStudio',
    name             VARCHAR(120)      NOT NULL,
    phone            VARCHAR(20)       NOT NULL COMMENT 'Normalizado: solo dígitos con lada (ej. 525512345678)',
    email            VARCHAR(160)      NULL     COMMENT 'Correo opcional para cuentas de clientes',
    password_hash    VARCHAR(255)      NULL     COMMENT 'Hash seguro de contraseña (NULL si es invitado)',
    google_id        VARCHAR(120)      NULL     COMMENT 'ID de Google opcional',
    technical_notes  TEXT              NULL,
    no_show_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at       TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_clients_tenant_id (tenant_id, id),
    UNIQUE KEY uq_clients_tenant_global (tenant_id, global_user_id),
    UNIQUE KEY uq_clients_tenant_phone (tenant_id, phone),
    UNIQUE KEY uq_clients_tenant_email (tenant_id, email),
    UNIQUE KEY uq_clients_tenant_google (tenant_id, google_id),
    KEY idx_clients_tenant_name (tenant_id, name),
    CONSTRAINT fk_clients_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_clients_global_user FOREIGN KEY (global_user_id)
        REFERENCES global_users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5b. client_addresses · Direcciones guardadas del cliente ("Mis direcciones")
-- -----------------------------------------------------------------------------
CREATE TABLE client_addresses (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    global_user_id  INT UNSIGNED NULL,
    tenant_id       INT UNSIGNED NOT NULL,
    client_id       INT UNSIGNED NOT NULL,
    label           VARCHAR(60)  NULL COMMENT 'Etiqueta corta ej. Casa, Trabajo',
    property_type   ENUM('casa', 'departamento', 'residencia', 'oficina') NOT NULL DEFAULT 'casa',
    street          VARCHAR(160) NOT NULL,
    ext_number      VARCHAR(30)  NOT NULL,
    int_number      VARCHAR(30)  NULL,
    neighborhood    VARCHAR(120) NOT NULL,
    cross_streets   VARCHAR(200) NULL,
    city            VARCHAR(120) NOT NULL,
    state           VARCHAR(120) NOT NULL,
    postal_code     VARCHAR(10)  NOT NULL,
    is_default      TINYINT(1)   NOT NULL DEFAULT 0,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_client_addresses_global (global_user_id, is_default, id),
    KEY idx_client_addresses_client (tenant_id, client_id, is_default, id),
    CONSTRAINT fk_client_addresses_global FOREIGN KEY (global_user_id)
        REFERENCES global_users (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_client_addresses_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_client_addresses_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. appointments · Citas
-- -----------------------------------------------------------------------------
CREATE TABLE appointments (
    id                INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id         INT UNSIGNED      NOT NULL,
    client_id         INT UNSIGNED      NOT NULL,
    staff_id          INT UNSIGNED      NOT NULL,
    service_id        INT UNSIGNED      NOT NULL,
    appointment_date  DATE              NOT NULL,
    start_time        TIME              NOT NULL,
    end_time          TIME              NOT NULL COMMENT 'start_time + duración del servicio',
    buffer_minutes    SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Snapshot de la limpieza al reservar',
    total_price       DECIMAL(10,2)     NOT NULL COMMENT 'Snapshot del precio al reservar',
    status            ENUM('pending', 'confirmed', 'in_progress', 'completed', 'cancelled', 'no_show') NOT NULL DEFAULT 'pending',
    client_notes      VARCHAR(500)      NULL,
    client_email      VARCHAR(160)      NULL,
    payment_status    ENUM('unpaid', 'pending', 'paid', 'refunded') NOT NULL DEFAULT 'unpaid',
    deposit_amount    DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
    mp_payment_id     VARCHAR(100)      NULL,
    created_at        TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    -- Agenda del día / cálculo de disponibilidad y detección de traslapes.
    KEY idx_appt_staff_day   (tenant_id, staff_id, appointment_date, start_time),
    KEY idx_appt_day         (tenant_id, appointment_date, start_time),
    KEY idx_appt_status_day  (tenant_id, status, appointment_date),
    KEY idx_appt_client      (tenant_id, client_id, appointment_date),
    KEY idx_appt_service     (tenant_id, service_id),
    CONSTRAINT fk_appt_tenant  FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_appt_client  FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_appt_staff   FOREIGN KEY (tenant_id, staff_id)
        REFERENCES staff (tenant_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_appt_service FOREIGN KEY (tenant_id, service_id)
        REFERENCES services (tenant_id, id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_appt_range  CHECK (end_time > start_time),
    CONSTRAINT chk_appt_price  CHECK (total_price >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. tenant_gallery · Galería y carrusel de fotos de trabajos
-- -----------------------------------------------------------------------------
CREATE TABLE tenant_gallery (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED      NOT NULL,
    image_url   VARCHAR(255)      NOT NULL,
    title       VARCHAR(120)      NULL COMMENT 'Título o descripción corta del trabajo',
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_tenant_gallery_tenant_id (tenant_id, id),
    KEY idx_tenant_gallery_tenant_order (tenant_id, sort_order, id),
    CONSTRAINT fk_tenant_gallery_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. tenant_schedules · Horario general de trabajo y descanso del negocio
-- -----------------------------------------------------------------------------
CREATE TABLE tenant_schedules (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED     NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL COMMENT '0=Dom, 1=Lun ... 6=Sab',
    start_time  TIME             NOT NULL,
    end_time    TIME             NOT NULL,
    break_start TIME             NULL,
    break_end   TIME             NULL,

    PRIMARY KEY (id),
    UNIQUE KEY uq_tenant_sched_day (tenant_id, day_of_week),
    CONSTRAINT fk_tenant_sched_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_tenant_sched_dow   CHECK (day_of_week BETWEEN 0 AND 6),
    CONSTRAINT chk_tenant_sched_range CHECK (end_time > start_time),
    CONSTRAINT chk_tenant_sched_break CHECK (
        (break_start IS NULL AND break_end IS NULL)
        OR (break_start IS NOT NULL AND break_end IS NOT NULL
            AND break_end > break_start
            AND break_start >= start_time
            AND break_end <= end_time)
    )
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. products · Catálogo opcional de productos en venta
-- -----------------------------------------------------------------------------
CREATE TABLE products (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED      NOT NULL,
    name        VARCHAR(120)      NOT NULL,
    description TEXT              NULL,
    price          DECIMAL(10,2)     NOT NULL,
    stock_quantity INT UNSIGNED      NOT NULL DEFAULT 0,
    image_url   VARCHAR(500)      NULL,
    is_active   TINYINT(1)        NOT NULL DEFAULT 1,
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_products_tenant_id (tenant_id, id),
    KEY idx_products_tenant_active (tenant_id, is_active, sort_order, id),
    CONSTRAINT fk_products_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_products_price CHECK (price >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 10. promotions · Anuncios / promociones del estudio (imagen, video o link)
-- -----------------------------------------------------------------------------
CREATE TABLE promotions (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED      NOT NULL,
    title       VARCHAR(140)      NULL,
    description VARCHAR(500)      NULL,
    media_type  ENUM('image','video','link') NOT NULL DEFAULT 'image',
    media_url   VARCHAR(500)      NOT NULL,
    link_url    VARCHAR(500)      NULL,
    is_active   TINYINT(1)        NOT NULL DEFAULT 1,
    sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_promotions_tenant_id (tenant_id, id),
    KEY idx_promotions_tenant_active (tenant_id, is_active, sort_order, id),
    CONSTRAINT fk_promotions_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 11. client_notifications · Notificaciones de confirmación y recordatorios
-- -----------------------------------------------------------------------------
CREATE TABLE client_notifications (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id       INT UNSIGNED NOT NULL,
    client_id       INT UNSIGNED NOT NULL,
    appointment_id  INT UNSIGNED NOT NULL,
    kind            ENUM('confirmed','cancelled','reminder_2h','reminder_15m') NOT NULL,
    title           VARCHAR(160) NOT NULL,
    body            VARCHAR(400) NOT NULL,
    is_read         TINYINT(1)   NOT NULL DEFAULT 0,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_notif_appt_kind (tenant_id, appointment_id, kind),
    KEY idx_notif_client (tenant_id, client_id, is_read, created_at),
    CONSTRAINT fk_notif_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notif_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notif_appt FOREIGN KEY (appointment_id)
        REFERENCES appointments (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 12. service_categories · Categorías de servicios configuradas por el negocio
-- -----------------------------------------------------------------------------
CREATE TABLE service_categories (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id  INT UNSIGNED NOT NULL,
    name       VARCHAR(80)  NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_service_cat_tenant_name (tenant_id, name),
    CONSTRAINT fk_service_cat_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 13. product_orders y product_order_items · Carrito y pedidos para recoger en sucursal
-- -----------------------------------------------------------------------------
CREATE TABLE product_orders (
    id              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id       INT UNSIGNED      NOT NULL,
    client_id       INT UNSIGNED      NULL,
    order_code      VARCHAR(24)       NOT NULL,
    client_name     VARCHAR(120)      NOT NULL,
    client_phone    VARCHAR(20)       NOT NULL,
    client_email    VARCHAR(160)      NULL,
    notes           VARCHAR(500)      NULL,
    total_amount    DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
    pickup_method    ENUM('branch_pickup', 'home_delivery') NOT NULL DEFAULT 'branch_pickup',
    delivery_address JSON              NULL,
    payment_method  ENUM('pay_at_branch', 'mercado_pago') NOT NULL DEFAULT 'pay_at_branch',
    payment_status  ENUM('pending', 'paid', 'refunded') NOT NULL DEFAULT 'pending',
    mp_payment_id   VARCHAR(100)      NULL,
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

CREATE TABLE product_order_items (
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

-- -----------------------------------------------------------------------------
-- 14. chat_messages · Chat directo entre negocio (Admin) y cliente (Portal)
-- -----------------------------------------------------------------------------
CREATE TABLE chat_messages (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED NOT NULL,
    client_id   INT UNSIGNED NOT NULL,
    sender_type ENUM('client', 'admin') NOT NULL,
    message     TEXT         NOT NULL,
    is_read     TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_chat_thread (tenant_id, client_id, id),
    KEY idx_chat_unread (tenant_id, sender_type, is_read, client_id),
    KEY idx_chat_created (tenant_id, created_at),
    CONSTRAINT fk_chat_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_chat_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 15. call_sessions · Llamadas de voz WebRTC dentro de la app (Cliente <-> Admin)
-- -----------------------------------------------------------------------------
CREATE TABLE call_sessions (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id         INT UNSIGNED NOT NULL,
    client_id         INT UNSIGNED NOT NULL,
    caller_type       ENUM('client', 'admin') NOT NULL,
    status            ENUM('ringing', 'active', 'ended', 'rejected', 'missed') NOT NULL DEFAULT 'ringing',
    offer_sdp         MEDIUMTEXT   NULL,
    answer_sdp        MEDIUMTEXT   NULL,
    caller_candidates JSON         NULL,
    callee_candidates JSON         NULL,
    started_at        TIMESTAMP    NULL DEFAULT NULL,
    ended_at          TIMESTAMP    NULL DEFAULT NULL,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_call_tenant_status (tenant_id, status, id),
    KEY idx_call_tenant_client (tenant_id, client_id, status, id),
    CONSTRAINT fk_call_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_call_client FOREIGN KEY (tenant_id, client_id)
        REFERENCES clients (tenant_id, id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 16. onboarding_registrations · Registro B2B + OTP + Suscripción Mercado Pago
-- -----------------------------------------------------------------------------
CREATE TABLE onboarding_registrations (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    business_name         VARCHAR(120) NOT NULL,
    slug                  VARCHAR(63)  NOT NULL,
    plan_slug             VARCHAR(64)  NOT NULL DEFAULT 'mistudio-plus-1m',
    owner_name            VARCHAR(120) NOT NULL,
    owner_email           VARCHAR(160) NOT NULL,
    owner_recovery_email  VARCHAR(160) NULL,
    owner_phone           VARCHAR(30)  NOT NULL,
    accepted_terms_at     DATETIME     NULL,
    password_hash         VARCHAR(255) NULL,
    external_user_id      VARCHAR(120) NULL,
    otp_code_hash         VARCHAR(255) NULL,
    otp_channel           ENUM('email', 'sms', 'whatsapp') NOT NULL DEFAULT 'email',
    otp_expires_at        DATETIME     NULL,
    otp_verified_at       DATETIME     NULL,
    tenant_id             INT UNSIGNED NULL,
    payment_method        ENUM('card_subscription', 'spei') NULL,
    mp_preapproval_id     VARCHAR(100) NULL,
    mp_payment_id         VARCHAR(100) NULL,
    spei_clabe            VARCHAR(64)  NULL,
    spei_bank             VARCHAR(80)  NULL,
    spei_reference        VARCHAR(120) NULL,
    spei_ticket_url       VARCHAR(500) NULL,
    amount                DECIMAL(10,2) NOT NULL DEFAULT 10.00,
    status                ENUM('pending_payment', 'otp_pending', 'otp_verified', 'payment_pending', 'paid', 'expired') NOT NULL DEFAULT 'pending_payment',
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
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 17. payment_transactions · Auditoría de pagos (Suscripción, Anticipos y Pedidos)
-- -----------------------------------------------------------------------------
CREATE TABLE payment_transactions (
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
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 18. subscription_plans · Plan comercial MiStudio Plus (frecuencias dinámicas)
-- -----------------------------------------------------------------------------
CREATE TABLE subscription_plans (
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
    ('mistudio-plus-12m', 'MiStudio Plus - Anual',      '1 Año',   12, 'months', 20.00, 'MXN', 3);

