<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Time;

final class StaffScheduleRepository extends Repository
{
    private const COLUMNS = 'ss.staff_id, ss.day_of_week, ss.start_time, ss.end_time, ss.break_start, ss.break_end';

    /** @return list<array<string, mixed>> */
    public function forStaff(int $tenantId, int $staffId): array
    {
        $rows = $this->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM staff_schedules ss
             WHERE ss.tenant_id = :tenant_id AND ss.staff_id = :staff_id
             ORDER BY ss.day_of_week',
            ['tenant_id' => $tenantId, 'staff_id' => $staffId],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * Todos los horarios del tenant agrupados por especialista.
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function groupedByStaff(int $tenantId): array
    {
        $rows = $this->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM staff_schedules ss
             WHERE ss.tenant_id = :tenant_id
             ORDER BY ss.staff_id, ss.day_of_week',
            ['tenant_id' => $tenantId],
        );

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['staff_id']][] = $this->hydrate($row);
        }

        return $grouped;
    }

    /**
     * Turnos de un día de la semana, solo de especialistas activos.
     *
     * @return list<array<string, mixed>>
     */
    public function forDay(int $tenantId, int $dayOfWeek): array
    {
        $rows = $this->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM staff_schedules ss
             INNER JOIN staff s ON s.tenant_id = ss.tenant_id AND s.id = ss.staff_id
             WHERE ss.tenant_id = :tenant_id AND ss.day_of_week = :day_of_week AND s.is_active = 1',
            ['tenant_id' => $tenantId, 'day_of_week' => $dayOfWeek],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public function findForStaffDay(int $tenantId, int $staffId, int $dayOfWeek): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM staff_schedules ss
             WHERE ss.tenant_id = :tenant_id AND ss.staff_id = :staff_id AND ss.day_of_week = :day_of_week',
            ['tenant_id' => $tenantId, 'staff_id' => $staffId, 'day_of_week' => $dayOfWeek],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * Reemplaza la semana completa del especialista. Debe llamarse dentro de una transacción.
     *
     * @param list<array{day_of_week:int, start_time:string, end_time:string, break_start:?string, break_end:?string}> $schedules
     */
    public function replaceForStaff(int $tenantId, int $staffId, array $schedules): void
    {
        $this->run(
            'DELETE FROM staff_schedules WHERE tenant_id = :tenant_id AND staff_id = :staff_id',
            ['tenant_id' => $tenantId, 'staff_id' => $staffId],
        );

        foreach ($schedules as $schedule) {
            $this->insertRow('staff_schedules', $tenantId, [
                'staff_id'    => $staffId,
                'day_of_week' => $schedule['day_of_week'],
                'start_time'  => $schedule['start_time'],
                'end_time'    => $schedule['end_time'],
                'break_start' => $schedule['break_start'],
                'break_end'   => $schedule['break_end'],
            ]);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        return [
            'staff_id'    => (int) $row['staff_id'],
            'day_of_week' => (int) $row['day_of_week'],
            'start_time'  => Time::short($row['start_time']),
            'end_time'    => Time::short($row['end_time']),
            'break_start' => Time::short($row['break_start']),
            'break_end'   => Time::short($row['break_end']),
        ];
    }
}
