<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Time;

/**
 * Horario general de trabajo y descanso del negocio (por día de la semana).
 */
final class TenantScheduleRepository extends Repository
{
    private const COLUMNS = 'day_of_week, start_time, end_time, break_start, break_end';

    /** @return list<array<string, mixed>> */
    public function forTenant(int $tenantId): array
    {
        $rows = $this->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM tenant_schedules
             WHERE tenant_id = :tenant_id
             ORDER BY day_of_week',
            ['tenant_id' => $tenantId],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public function findForDay(int $tenantId, int $dayOfWeek): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM tenant_schedules
             WHERE tenant_id = :tenant_id AND day_of_week = :day_of_week',
            ['tenant_id' => $tenantId, 'day_of_week' => $dayOfWeek],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * Reemplaza el horario semanal completo del negocio. Llamar dentro de una transacción.
     *
     * @param list<array{day_of_week:int, start_time:string, end_time:string, break_start:?string, break_end:?string}> $schedules
     */
    public function replaceForTenant(int $tenantId, array $schedules): void
    {
        $this->run(
            'DELETE FROM tenant_schedules WHERE tenant_id = :tenant_id',
            ['tenant_id' => $tenantId],
        );

        foreach ($schedules as $schedule) {
            $this->insertRow('tenant_schedules', $tenantId, [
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
            'day_of_week' => (int) $row['day_of_week'],
            'start_time'  => Time::short($row['start_time']),
            'end_time'    => Time::short($row['end_time']),
            'break_start' => Time::short($row['break_start']),
            'break_end'   => Time::short($row['break_end']),
        ];
    }
}
