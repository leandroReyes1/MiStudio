<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AppointmentRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\StaffRepository;
use App\Repositories\StaffScheduleRepository;
use App\Repositories\TenantRepository;
use App\Repositories\TenantScheduleRepository;
use App\Support\BookingPolicy;
use App\Support\Time;
use App\Support\Validator;
use DateTimeImmutable;

/**
 * Cálculo de disponibilidad en tiempo real.
 *
 * Modelo: todo se convierte a minutos desde medianoche y se trabaja con
 * intervalos semiabiertos [inicio, fin).
 *
 *   libre(staff) = turno_del_día − descanso − Σ(cita.start → cita.end + cita.buffer)
 *   slot válido  = t alineado a slot_interval, con [t, t + duración + buffer) ⊆ libre
 */
final class AvailabilityService
{
    public function __construct(
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly StaffScheduleRepository $schedules,
        private readonly TenantScheduleRepository $tenantSchedules,
        private readonly TenantRepository $tenants,
        private readonly AppointmentRepository $appointments,
        private readonly BookingPolicy $policy,
    ) {
    }

    /**
     * Endpoint público: horarios libres para (fecha, servicio, ?especialista).
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function forDate(int $tenantId, array $query): array
    {
        $v = new Validator($query);
        $date = $v->date('date', required: true);
        $serviceId = $v->int('service_id', required: true, min: 1);
        $staffId = $v->int('staff_id', min: 1);
        $v->validate();

        $this->assertBookableDate($date);
        $this->appointments->syncTimeStatuses($tenantId);

        $service = $this->services->find($tenantId, $serviceId);
        if ($service === null || !$service['is_active']) {
            throw new NotFoundException('El servicio no existe o no está disponible.');
        }

        $staffById = $this->activeStaff($tenantId, $staffId);
        $duration = $service['duration_minutes'];
        $block = $duration + $service['buffer_minutes'];

        $closure = $this->activeClosure($tenantId);
        $earliest = $this->effectiveEarliestStart($tenantId, $date, $closure);

        $slots = [];
        if ($earliest !== null) {
            foreach ($this->freeSlots($tenantId, $date, $block, array_keys($staffById), $earliest) as $start => $ids) {
                $slots[] = [
                    'start' => Time::fromMinutes($start),
                    'end'   => Time::fromMinutes($start + $duration),
                    'staff' => array_map(static fn (int $id): array => [
                        'id'         => $id,
                        'name'       => $staffById[$id]['name'],
                        'avatar_url' => $staffById[$id]['avatar_url'],
                    ], $ids),
                ];
            }
        }

        $step = $this->slotIntervalForTenant($tenantId);

        return [
            'date'               => $date,
            'day_of_week'        => self::dayOfWeek($date),
            'staff_id'           => $staffId,
            'slot_interval'      => $step,
            'schedule_slot_mode' => $step === 60 ? 'hourly' : 'free',
            'closure'            => $closure,
            'service'       => [
                'id'               => $service['id'],
                'name'             => $service['name'],
                'duration_minutes' => $duration,
                'price'            => $service['price'],
            ],
            'slots'         => $slots,
        ];
    }

    /**
     * Disponibilidad día a día de un mes completo para exportar calendario de historias.
     *
     * Estados por día:
     *  - past      : fecha anterior a hoy
     *  - closed    : sin horario laboral (o cerrado temporalmente)
     *  - available : ocupación < 45 % (Disponible)
     *  - limited   : ocupación 45 %–84 % (Pocos espacios)
     *  - full      : ocupación >= 85 % o sin hueco para el servicio más corto (Lleno)
     *
     * @param array<string, mixed> $query month=YYYY-MM, staff_id?
     * @return array<string, mixed>
     */
    public function monthAvailability(int $tenantId, array $query): array
    {
        $now = $this->now();
        $this->appointments->syncTimeStatuses($tenantId);
        $today = $now->format('Y-m-d');
        $monthRaw = trim((string) ($query['month'] ?? $now->format('Y-m')));
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $monthRaw, $m)) {
            throw new ValidationException(['month' => 'Formato de mes inválido (usa YYYY-MM).']);
        }
        $year = (int) $m[1];
        $monthNum = (int) $m[2];

        $v = new Validator($query);
        $staffId = $v->int('staff_id', min: 1);
        $v->validate();

        $staffById = [];
        if ($staffId !== null) {
            $member = $this->staff->find($tenantId, $staffId);
            if ($member === null || !$member['is_active']) {
                throw new NotFoundException('El especialista no existe o no está activo.');
            }
            $staffById[(int) $member['id']] = $member;
        } else {
            foreach ($this->staff->all($tenantId, onlyActive: true) as $member) {
                $staffById[(int) $member['id']] = $member;
            }
        }

        // Duración mínima de un servicio activo para saber si realmente cabe una cita más.
        $minBlock = 30;
        $activeServices = $this->services->all($tenantId, onlyActive: true);
        if ($activeServices !== []) {
            $minBlock = min(array_map(
                static fn (array $s): int => max(5, (int) $s['duration_minutes'] + (int) $s['buffer_minutes']),
                $activeServices,
            ));
        }

        // Horarios del negocio y del equipo cargados una sola vez.
        $businessByDow = [];
        foreach ($this->tenantSchedules->forTenant($tenantId) as $row) {
            $businessByDow[(int) $row['day_of_week']] = $row;
        }
        $staffSchedulesById = [];
        foreach ($this->schedules->groupedByStaff($tenantId) as $sid => $rows) {
            foreach ($rows as $row) {
                $staffSchedulesById[$sid][(int) $row['day_of_week']] = $row;
            }
        }

        $firstDate = sprintf('%04d-%02d-01', $year, $monthNum);
        $daysInMonth = (int) (new DateTimeImmutable($firstDate))->format('t');
        $lastDate = sprintf('%04d-%02d-%02d', $year, $monthNum, $daysInMonth);

        $busyByDateStaff = [];
        $countByDate = [];
        foreach ($this->appointments->busyBlocksForRange($tenantId, $firstDate, $lastDate, $staffId) as $b) {
            $d = $b['appointment_date'];
            $sid = $b['staff_id'];
            $start = Time::toMinutes($b['start_time']);
            $end = Time::toMinutes($b['end_time']) + $b['buffer_minutes'];
            $busyByDateStaff[$d][$sid][] = [$start, $end];
            $countByDate[$d] = ($countByDate[$d] ?? 0) + 1;
        }

        $closure = $this->activeClosure($tenantId);
        $summary = ['available' => 0, 'limited' => 0, 'full' => 0, 'closed' => 0, 'past' => 0];
        $days = [];

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $year, $monthNum, $day);
            $dow = self::dayOfWeek($date);
            $apptsCount = $countByDate[$date] ?? 0;

            if ($date < $today) {
                $status = 'past';
                $occupancy = 0.0;
                $totalMin = 0;
                $freeMin = 0;
            } else {
                $earliest = $this->effectiveEarliestStart($tenantId, $date, $closure);
                $totalMin = 0;
                $freeMin = 0;
                $hasBookableSlot = false;

                if ($earliest !== null && $staffById !== []) {
                    foreach ($staffById as $sid => $member) {
                        $sched = !empty($member['use_business_schedule'])
                            ? ($businessByDow[$dow] ?? null)
                            : ($staffSchedulesById[$sid][$dow] ?? null);

                        if ($sched === null) {
                            continue;
                        }

                        $work = [[Time::toMinutes($sched['start_time']), Time::toMinutes($sched['end_time'])]];
                        if ($sched['break_start'] !== null) {
                            $work = self::subtract($work, [[Time::toMinutes($sched['break_start']), Time::toMinutes($sched['break_end'])]]);
                        }
                        if ($earliest > 0) {
                            $work = self::subtract($work, [[0, $earliest]]);
                        }

                        $staffTotal = 0;
                        foreach ($work as [$ws, $we]) {
                            $staffTotal += max(0, $we - $ws);
                        }
                        if ($staffTotal <= 0) {
                            continue;
                        }
                        $totalMin += $staffTotal;

                        $busy = $busyByDateStaff[$date][$sid] ?? [];
                        $freeIntervals = $busy === [] ? $work : self::subtract($work, $busy);
                        foreach ($freeIntervals as [$fs, $fe]) {
                            $len = max(0, $fe - $fs);
                            $freeMin += $len;
                            if ($len >= $minBlock) {
                                $hasBookableSlot = true;
                            }
                        }
                    }
                }

                if ($totalMin <= 0) {
                    $status = 'closed';
                    $occupancy = 0.0;
                } else {
                    $occupancy = max(0.0, min(1.0, 1.0 - ($freeMin / $totalMin)));
                    if (!$hasBookableSlot || $occupancy >= 0.85) {
                        $status = 'full';
                    } elseif ($occupancy >= 0.45) {
                        $status = 'limited';
                    } else {
                        $status = 'available';
                    }
                }
            }

            $summary[$status]++;
            $days[] = [
                'date'               => $date,
                'day'                => $day,
                'day_of_week'        => $dow,
                'status'             => $status,
                'occupancy'          => round($occupancy, 2),
                'total_minutes'      => $totalMin,
                'free_minutes'       => $freeMin,
                'appointments_count' => $apptsCount,
            ];
        }

        return [
            'month'        => $monthRaw,
            'year'         => $year,
            'month_number' => $monthNum,
            'staff_id'     => $staffId,
            'today'        => $today,
            'summary'      => $summary,
            'days'         => $days,
        ];
    }

    /**
     * Núcleo del algoritmo.
     *
     * @param list<int> $staffIds
     * @return array<int, list<int>> minuto_de_inicio => [staff_id, ...] (menos cargado primero)
     */
    public function freeSlots(int $tenantId, string $date, int $blockMinutes, array $staffIds, int $earliestStart = 0): array
    {
        ['intervals' => $intervals, 'load' => $load] = $this->freeIntervalsByStaff($tenantId, $date, $staffIds);
        $step = $this->slotIntervalForTenant($tenantId);
        $slots = [];

        foreach ($intervals as $staffId => $ranges) {
            foreach ($ranges as [$from, $to]) {
                $t = (int) (ceil(max($from, $earliestStart) / $step) * $step);
                for (; $t + $blockMinutes <= $to; $t += $step) {
                    $slots[$t][] = $staffId;
                }
            }
        }

        ksort($slots);
        foreach ($slots as &$ids) {
            $ids = self::byLoad($ids, $load);
        }
        unset($ids);

        return $slots;
    }

    /** Intervalo de slots del negocio: 60 min en modo fijo por hora, o policy->slotInterval (15 min) en modo libre. */
    private function slotIntervalForTenant(int $tenantId): int
    {
        $tenant = $this->tenants->findById($tenantId);

        return (($tenant['schedule_slot_mode'] ?? 'free') === 'hourly') ? 60 : $this->policy->slotInterval;
    }

    /**
     * Especialistas que pueden atender exactamente [start, end) (sin alineación a slots).
     * Usado por "Cualquier especialista" al confirmar la reserva.
     *
     * @param list<int> $staffIds
     * @return list<int> ordenados por menor carga del día
     */
    public function staffFreeAt(int $tenantId, string $date, int $start, int $end, array $staffIds): array
    {
        ['intervals' => $intervals, 'load' => $load] = $this->freeIntervalsByStaff($tenantId, $date, $staffIds);

        $free = [];
        foreach ($intervals as $staffId => $ranges) {
            foreach ($ranges as [$from, $to]) {
                if ($from <= $start && $end <= $to) {
                    $free[] = $staffId;
                    break;
                }
            }
        }

        return self::byLoad($free, $load);
    }

    /** ¿[start, end) cabe en el turno y no pisa el descanso? */
    public function fitsSchedule(?array $schedule, int $start, int $end): bool
    {
        if ($schedule === null) {
            return false;
        }

        if ($start < Time::toMinutes($schedule['start_time']) || $end > Time::toMinutes($schedule['end_time'])) {
            return false;
        }

        if ($schedule['break_start'] !== null) {
            $breakStart = Time::toMinutes($schedule['break_start']);
            $breakEnd = Time::toMinutes($schedule['break_end']);
            if ($start < $breakEnd && $end > $breakStart) {
                return false;
            }
        }

        return true;
    }

    /** Rechaza fechas pasadas o fuera de la ventana de reserva. */
    public function assertBookableDate(string $date): void
    {
        $today = $this->now()->format('Y-m-d');
        $limit = $this->now()->modify("+{$this->policy->maxDaysAhead} days")->format('Y-m-d');

        if ($date < $today) {
            throw new ValidationException(['date' => 'La fecha ya pasó.']);
        }
        if ($date > $limit) {
            throw new ValidationException(['date' => "Solo se puede reservar con hasta {$this->policy->maxDaysAhead} días de anticipación."]);
        }
    }

    /** Primer minuto reservable del día (hoy: ahora + anticipación mínima). */
    public function earliestStart(string $date): int
    {
        $now = $this->now();
        if ($date !== $now->format('Y-m-d')) {
            return 0;
        }

        return Time::toMinutes($now->format('H:i')) + $this->policy->minNoticeMinutes;
    }

    /**
     * Cierre temporal activo del negocio (o estado abierto si ya venció / no existe).
     *
     * @return array{is_closed: bool, closed_until: ?string, date: ?string, time: ?string, reason: ?string}
     */
    public function activeClosure(int $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? [];

        return TenantSettingsService::formatClosure($tenant, $this->now());
    }

    /**
     * Primer minuto reservable considerando cierre temporal.
     * Devuelve null si toda la fecha cae antes de la reapertura.
     *
     * @param array{is_closed: bool, closed_until: ?string, date: ?string, time: ?string, reason: ?string}|null $closure
     */
    public function effectiveEarliestStart(int $tenantId, string $date, ?array $closure = null): ?int
    {
        $earliest = $this->earliestStart($date);
        $closure ??= $this->activeClosure($tenantId);

        if (!$closure['is_closed'] || $closure['date'] === null || $closure['time'] === null) {
            return $earliest;
        }

        if ($date < $closure['date']) {
            return null;
        }

        if ($date === $closure['date']) {
            return max($earliest, Time::toMinutes($closure['time']));
        }

        return $earliest;
    }

    /**
     * Resuelve el turno real del día para un especialista:
     * si usa horario completo del negocio, toma tenant_schedules; si no, staff_schedules.
     *
     * @param array<string, mixed> $member
     * @return array<string, mixed>|null
     */
    public function effectiveScheduleForStaffDay(int $tenantId, array $member, int $dayOfWeek): ?array
    {
        if (!empty($member['use_business_schedule'])) {
            return $this->tenantSchedules->findForDay($tenantId, $dayOfWeek);
        }

        return $this->schedules->findForStaffDay($tenantId, (int) $member['id'], $dayOfWeek);
    }

    public static function dayOfWeek(string $date): int
    {
        return (int) (new DateTimeImmutable($date))->format('w');
    }

    /**
     * Resta intervalos ocupados a intervalos libres.
     *
     * @param list<array{int,int}> $free
     * @param list<array{int,int}> $busy
     * @return list<array{int,int}>
     */
    public static function subtract(array $free, array $busy): array
    {
        usort($busy, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $result = [];

        foreach ($free as [$freeStart, $freeEnd]) {
            $cursor = $freeStart;

            foreach ($busy as [$busyStart, $busyEnd]) {
                if ($busyEnd <= $cursor || $busyStart >= $freeEnd) {
                    continue;
                }
                if ($busyStart > $cursor) {
                    $result[] = [$cursor, $busyStart];
                }
                $cursor = max($cursor, $busyEnd);
                if ($cursor >= $freeEnd) {
                    break;
                }
            }

            if ($cursor < $freeEnd) {
                $result[] = [$cursor, $freeEnd];
            }
        }

        return $result;
    }

    /**
     * @param list<int> $staffIds
     * @return array{intervals: array<int, list<array{int,int}>>, load: array<int, int>}
     */
    private function freeIntervalsByStaff(int $tenantId, string $date, array $staffIds): array
    {
        if ($staffIds === []) {
            return ['intervals' => [], 'load' => []];
        }

        $wanted = array_flip($staffIds);
        $dayOfWeek = self::dayOfWeek($date);

        $staffById = [];
        foreach ($this->staff->all($tenantId, onlyActive: true) as $member) {
            if (isset($wanted[$member['id']])) {
                $staffById[$member['id']] = $member;
            }
        }

        $businessDaySchedule = $this->tenantSchedules->findForDay($tenantId, $dayOfWeek);

        $customSchedules = [];
        foreach ($this->schedules->forDay($tenantId, $dayOfWeek) as $row) {
            if (isset($wanted[$row['staff_id']])) {
                $customSchedules[$row['staff_id']] = $row;
            }
        }

        $schedules = [];
        foreach ($staffById as $id => $member) {
            $resolved = !empty($member['use_business_schedule'])
                ? $businessDaySchedule
                : ($customSchedules[$id] ?? null);

            if ($resolved !== null) {
                $schedules[$id] = $resolved;
            }
        }

        $busy = [];
        $load = array_fill_keys($staffIds, 0);
        foreach ($this->appointments->busyBlocks($tenantId, $date) as $block) {
            $staffId = $block['staff_id'];
            if (!isset($wanted[$staffId])) {
                continue;
            }
            $start = Time::toMinutes($block['start_time']);
            $end = Time::toMinutes($block['end_time']) + $block['buffer_minutes'];
            $busy[$staffId][] = [$start, $end];
            $load[$staffId] += $end - $start;
        }

        $intervals = [];
        foreach ($schedules as $staffId => $schedule) {
            $blocked = $busy[$staffId] ?? [];
            if ($schedule['break_start'] !== null) {
                $blocked[] = [Time::toMinutes($schedule['break_start']), Time::toMinutes($schedule['break_end'])];
            }

            $intervals[$staffId] = self::subtract(
                [[Time::toMinutes($schedule['start_time']), Time::toMinutes($schedule['end_time'])]],
                $blocked,
            );
        }

        return ['intervals' => $intervals, 'load' => $load];
    }

    /** @return array<int, array<string, mixed>> */
    private function activeStaff(int $tenantId, ?int $staffId): array
    {
        if ($staffId !== null) {
            $member = $this->staff->find($tenantId, $staffId);
            if ($member === null || !$member['is_active']) {
                throw new NotFoundException('El especialista no existe o no está disponible.');
            }

            return [$member['id'] => $member];
        }

        $byId = [];
        foreach ($this->staff->all($tenantId, onlyActive: true) as $member) {
            $byId[$member['id']] = $member;
        }

        return $byId;
    }

    /**
     * @param list<int>        $ids
     * @param array<int, int>  $load
     * @return list<int>
     */
    private static function byLoad(array $ids, array $load): array
    {
        usort($ids, static fn (int $a, int $b): int => [$load[$a] ?? 0, $a] <=> [$load[$b] ?? 0, $b]);

        return $ids;
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now');
    }
}
