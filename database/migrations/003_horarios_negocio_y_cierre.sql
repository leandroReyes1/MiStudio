-- =============================================================================
--  Migración 003 · Horario general del negocio, modo de horario por miembro
--                  del equipo y cierre temporal del local
-- =============================================================================
USE citas_saas;

-- 1. Horario general de trabajo y descanso del negocio (por día de la semana)
CREATE TABLE IF NOT EXISTS tenant_schedules (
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

-- 2. Bandera en staff: horario completo del negocio (1) vs personalizado (0)
ALTER TABLE staff
    ADD COLUMN use_business_schedule TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1=Horario completo del negocio, 0=Horario personalizado'
        AFTER is_active;

-- 3. Cierre temporal del negocio en tenants
ALTER TABLE tenants
    ADD COLUMN closed_until   DATETIME     NULL COMMENT 'Cerrado temporalmente hasta esta fecha/hora' AFTER threads_url,
    ADD COLUMN closure_reason VARCHAR(255) NULL COMMENT 'Motivo opcional del cierre temporal' AFTER closed_until;
