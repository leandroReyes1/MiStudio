-- Migración 009: Estado automático "En proceso" (in_progress) y recordatorio 15 minutos antes (reminder_15m).
-- Compatible con MySQL 8.x.

ALTER TABLE appointments
    MODIFY COLUMN status ENUM('pending', 'confirmed', 'in_progress', 'completed', 'cancelled', 'no_show') NOT NULL DEFAULT 'pending';

ALTER TABLE client_notifications
    MODIFY COLUMN kind ENUM('confirmed', 'cancelled', 'reminder_2h', 'reminder_30m', 'reminder_15m') NOT NULL;

UPDATE client_notifications
   SET kind = 'reminder_15m'
 WHERE kind = 'reminder_30m';

ALTER TABLE client_notifications
    MODIFY COLUMN kind ENUM('confirmed', 'cancelled', 'reminder_2h', 'reminder_15m') NOT NULL;
