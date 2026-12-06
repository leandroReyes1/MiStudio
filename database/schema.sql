-- =============================================================================
--  Citas SaaS · Esquema multi-tenant para MySQL 8.0.16+
--  Importar en Laragon:  HeidiSQL > Archivo > Ejecutar archivo SQL
--                    o:  mysql -u root < database/schema.sql
-- =============================================================================
--  Decisiones de diseño:
--  * Cada tabla hija tiene UNIQUE (tenant_id, id) y las FKs entre tablas hijas
--    son COMPUESTAS (tenant_id, x_id). Así la BD impide físicamente que una cita
--    del tenant 1 apunte a un especialista/servicio/cliente del tenant 2.
--  * Todos los índices empiezan por tenant_id (toda consulta filtra por él).
--  * appointments guarda snapshots (total_price, buffer_minutes) para que
--    cambiar el precio o la limpieza de un servicio no altere citas existentes.
--    Bloque ocupado real = [start_time, end_time + buffer_minutes).
--  * Horas en TIME dentro de un mismo día (no se agendan citas que crucen medianoche).
-- =============================================================================

CREATE DATABASE IF NOT EXISTS citas_saas
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE citas_saas;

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
    price       DECIMAL(10,2)     NOT NULL,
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
    pickup_method   ENUM('branch_pickup') NOT NULL DEFAULT 'branch_pickup',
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


-- =============================================================================
--  SEED · Datos de prueba
--  Tenant 1 = negocio principal de ejemplo (slug "agenda", se abre en http://citas.test).
--  Tenant 2 = mínimo, solo para comprobar el aislamiento entre tenants.
--  Las citas usan CURDATE() para que la agenda de "hoy" siempre tenga datos.
-- =============================================================================

INSERT INTO tenants
    (id, name, slug, tagline, staff_label, address, maps_url, primary_color, secondary_color,
     logo_url, booking_notice, whatsapp_number, instagram_url, facebook_url, tiktok_url, x_url, threads_url)
VALUES
(1, 'Agenda', 'agenda',
    'Reserva tu cita en segundos',
    'Especialista',
    'Av. Álvaro Obregón 120, Roma Norte, CDMX',
    'https://maps.google.com/?q=Av.+%C3%81lvaro+Obreg%C3%B3n+120+Roma+Norte+CDMX',
    '#111827', '#F3F4F6',
    'https://ui-avatars.com/api/?name=Agenda&background=111827&color=FFFFFF&size=256&bold=true',
    'Tolerancia máxima de 10 minutos. Si no puedes asistir, avísanos por WhatsApp con al menos 2 horas de anticipación.',
    '525512345000',
    'https://instagram.com/agendademo',
    'https://facebook.com/agendademo',
    'https://www.tiktok.com/@agendademo',
    NULL,
    NULL),
(2, 'Luna Lash Studio', 'lashes',
    'Tu mirada, nuestra obra de arte',
    'Lashista',
    'Calle Durango 45, Condesa, CDMX',
    NULL,
    '#BE185D', '#FCE7F3',
    'https://ui-avatars.com/api/?name=Luna+Lash&background=BE185D&color=FFFFFF&size=256&bold=true',
    'Llega sin maquillaje en ojos. Retoques válidos hasta 3 semanas después de la aplicación.',
    '525598765000',
    'https://instagram.com/lunalashstudio',
    NULL, NULL, NULL, NULL);

INSERT INTO staff (id, tenant_id, name, specialty, avatar_url, commission_rate, is_active) VALUES
(1, 1, 'Carlos Ramírez',      'Fades y diseño',               'https://i.pravatar.cc/300?img=12', 40.00, 1),
(2, 1, 'Diego Hernández',     'Barba y afeitado clásico',     'https://i.pravatar.cc/300?img=15', 35.00, 1),
(3, 1, 'Miguel Ángel Torres', 'Cortes clásicos e infantiles', 'https://i.pravatar.cc/300?img=33', 35.00, 1),
(4, 2, 'Sofía Luna',          'Extensiones de pestañas',      'https://i.pravatar.cc/300?img=47', 45.00, 1);

-- Carlos: lunes a sábado 10:00-20:00, comida 14:00-15:00
-- Diego:  martes a sábado 09:00-18:00 (comida 13-14) y domingo 10:00-15:00
-- Miguel: lunes a viernes 09:00-17:00 (comida 13-14) y sábado 09:00-14:00
INSERT INTO staff_schedules (tenant_id, staff_id, day_of_week, start_time, end_time, break_start, break_end) VALUES
(1, 1, 1, '10:00:00', '20:00:00', '14:00:00', '15:00:00'),
(1, 1, 2, '10:00:00', '20:00:00', '14:00:00', '15:00:00'),
(1, 1, 3, '10:00:00', '20:00:00', '14:00:00', '15:00:00'),
(1, 1, 4, '10:00:00', '20:00:00', '14:00:00', '15:00:00'),
(1, 1, 5, '10:00:00', '20:00:00', '14:00:00', '15:00:00'),
(1, 1, 6, '10:00:00', '20:00:00', '14:00:00', '15:00:00'),
(1, 2, 0, '10:00:00', '15:00:00', NULL,       NULL),
(1, 2, 2, '09:00:00', '18:00:00', '13:00:00', '14:00:00'),
(1, 2, 3, '09:00:00', '18:00:00', '13:00:00', '14:00:00'),
(1, 2, 4, '09:00:00', '18:00:00', '13:00:00', '14:00:00'),
(1, 2, 5, '09:00:00', '18:00:00', '13:00:00', '14:00:00'),
(1, 2, 6, '09:00:00', '18:00:00', '13:00:00', '14:00:00'),
(1, 3, 1, '09:00:00', '17:00:00', '13:00:00', '14:00:00'),
(1, 3, 2, '09:00:00', '17:00:00', '13:00:00', '14:00:00'),
(1, 3, 3, '09:00:00', '17:00:00', '13:00:00', '14:00:00'),
(1, 3, 4, '09:00:00', '17:00:00', '13:00:00', '14:00:00'),
(1, 3, 5, '09:00:00', '17:00:00', '13:00:00', '14:00:00'),
(1, 3, 6, '09:00:00', '14:00:00', NULL,       NULL),
(2, 4, 1, '10:00:00', '19:00:00', '14:00:00', '15:00:00'),
(2, 4, 2, '10:00:00', '19:00:00', '14:00:00', '15:00:00'),
(2, 4, 3, '10:00:00', '19:00:00', '14:00:00', '15:00:00'),
(2, 4, 4, '10:00:00', '19:00:00', '14:00:00', '15:00:00'),
(2, 4, 5, '10:00:00', '19:00:00', '14:00:00', '15:00:00'),
(2, 4, 6, '10:00:00', '16:00:00', NULL,       NULL);

INSERT INTO services (id, tenant_id, category, name, description, price, duration_minutes, buffer_minutes, is_active) VALUES
(1, 1, 'Cortes',       'Corte Clásico',            'Tijera y máquina, lavado y peinado incluidos.',             180.00, 30, 10, 1),
(2, 1, 'Cortes',       'Fade / Degradado',         'Skin, low, mid o high fade con acabado a navaja.',          220.00, 45, 10, 1),
(3, 1, 'Cortes',       'Corte Infantil',           'Para menores de 12 años.',                                  150.00, 30,  5, 1),
(4, 1, 'Barba',        'Perfilado de Barba',       'Definición de líneas con navaja y aceite hidratante.',      120.00, 20,  5, 1),
(5, 1, 'Barba',        'Afeitado Clásico',         'Toalla caliente, espuma tradicional y navaja libre.',       200.00, 40, 10, 1),
(6, 1, 'Combos',       'Corte + Barba',            'Cualquier corte más perfilado o arreglo completo de barba.', 320.00, 60, 15, 1),
(7, 1, 'Tratamientos', 'Mascarilla Black Mask',    'Limpieza facial profunda con carbón activado.',             100.00, 15,  5, 1),
(8, 1, 'Tratamientos', 'Tinte de Barba',           'Cobertura de canas con tinte semipermanente.',              250.00, 45, 15, 0),
(9, 2, 'Pestañas',     'Extensiones Clásicas',     'Una extensión por pestaña natural. Duración 3-4 semanas.',  650.00, 120, 15, 1),
(10, 2, 'Pestañas',    'Lifting de Pestañas',      'Rizado natural con tinte incluido.',                        450.00, 60, 10, 1);

INSERT IGNORE INTO service_categories (tenant_id, name)
SELECT DISTINCT tenant_id, category FROM services;

INSERT INTO clients (id, tenant_id, name, phone, technical_notes, no_show_count) VALUES
(1, 1, 'Juan Pérez',      '525512345678', 'Navaja #2 en laterales, tijera arriba. Prefiere sin gel.',                0),
(2, 1, 'Roberto Sánchez', '525523456789', 'Barba: perfilado cuadrado. Piel sensible: after-shave sin alcohol.',      1),
(3, 1, 'Luis García',     '525534567890', 'Fade #0 a #3, raya marcada del lado izquierdo.',                         0),
(4, 1, 'Andrés Morales',  '525545678901', NULL,                                                                     2),
(5, 2, 'Mariana López',   '525556789012', 'Curvatura D 12mm, volumen ruso en esquinas. Alergia a látex.',          0);

-- Sin traslapes por especialista (considerando end_time + buffer_minutes).
INSERT INTO appointments
    (id, tenant_id, client_id, staff_id, service_id, appointment_date, start_time, end_time, buffer_minutes, total_price, status, client_notes)
VALUES
-- Hoy · Agenda
(1, 1, 4, 3, 3, CURDATE(), '09:00:00', '09:30:00',  5, 150.00, 'completed', 'Viene con su hijo.'),
(2, 1, 1, 1, 2, CURDATE(), '10:00:00', '10:45:00', 10, 220.00, 'confirmed', NULL),
(3, 1, 2, 2, 6, CURDATE(), '11:00:00', '12:00:00', 15, 320.00, 'pending',   'Quiero probar un fade bajo.'),
(4, 1, 3, 1, 1, CURDATE(), '12:00:00', '12:30:00', 10, 180.00, 'pending',   NULL),
(5, 1, 1, 2, 4, CURDATE(), '16:00:00', '16:20:00',  5, 120.00, 'cancelled', NULL),
-- Mañana
(6, 1, 3, 1, 6, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', '11:00:00', 15, 320.00, 'confirmed', NULL),
(7, 1, 2, 3, 1, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '15:00:00', '15:30:00', 10, 180.00, 'pending',   NULL),
-- Ayer
(8, 1, 4, 2, 5, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '10:00:00', '10:40:00', 10, 200.00, 'no_show',   NULL),
-- Hoy · Luna Lash Studio (otro tenant: NO debe verse desde el tenant 1)
(9, 2, 5, 4, 9, CURDATE(), '11:00:00', '13:00:00', 15, 650.00, 'confirmed', 'Primera vez con volumen.');

INSERT INTO tenant_gallery (tenant_id, image_url, title, sort_order) VALUES
(1, 'https://images.unsplash.com/photo-1503951914875-452162b0f3f1?auto=format&fit=crop&w=800&q=80', 'Fade y perfilado de barba', 1),
(1, 'https://images.unsplash.com/photo-1599351431202-1e0f0137899a?auto=format&fit=crop&w=800&q=80', 'Corte clásico con tijera', 2),
(1, 'https://images.unsplash.com/photo-1621605815971-fbc98d665033?auto=format&fit=crop&w=800&q=80', 'Afeitado tradicional con toalla caliente', 3),
(1, 'https://images.unsplash.com/photo-1517832606589-715786a51d93?auto=format&fit=crop&w=800&q=80', 'Diseño y acabado en navaja', 4);
