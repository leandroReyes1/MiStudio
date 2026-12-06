<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AppointmentRepository;
use App\Repositories\ClientRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\StaffRepository;
use App\Repositories\StaffScheduleRepository;
use App\Repositories\TenantRepository;
use App\Support\BookingPolicy;
use App\Support\Time;
use App\Support\Transaction;
use App\Support\Validator;
use DateTimeImmutable;

/**
 * Ciclo de vida de las citas: creación sin doble reserva y transiciones de estado.
 *
 * Anti doble-reserva (dentro de una transacción):
 *   1. SELECT ... FOR UPDATE sobre la fila del especialista (mutex por especialista).
 *   2. Verificación de turno/descanso.
 *   3. Verificación de traslape contra citas activas (end_time + buffer_minutes).
 *   4. INSERT con snapshot de precio y buffer.
 */
final class AppointmentService
{
    public const STATUSES = ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled', 'no_show'];

    /** Estados que ocupan agenda. */
    private const BLOCKING = ['pending', 'confirmed', 'in_progress', 'completed'];

    private const TRANSITIONS = [
        'pending'     => ['confirmed', 'completed', 'cancelled', 'no_show'],
        'confirmed'   => ['completed', 'cancelled', 'no_show'],
        'in_progress' => ['completed', 'no_show'],
        'completed'   => [],                        // estado final: no se puede confirmar ni cancelar
        'cancelled'   => ['confirmed'],             // reactivar solo si aún no pasa su horario
        'no_show'     => ['confirmed', 'completed'],
    ];

    public const STATUS_LABELS = [
        'pending'     => 'Pendiente',
        'confirmed'   => 'Confirmada',
        'in_progress' => 'En proceso',
        'completed'   => 'Completada',
        'cancelled'   => 'Cancelada',
        'no_show'     => 'No asistió',
    ];

    private const MAX_RANGE_DAYS = 62;

    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly StaffScheduleRepository $schedules,
        private readonly ClientRepository $clients,
        private readonly TenantRepository $tenants,
        private readonly AvailabilityService $availability,
        private readonly NotificationService $notifications,
        private readonly Transaction $transaction,
        private readonly BookingPolicy $policy,
    ) {
    }

    /**
     * @param array<string, mixed> $query date, date_to, staff_id, status
     * @return array{appointments: list<array<string, mixed>>, summary: array<string, mixed>, filters: array<string, mixed>}
     */
    public function list(int $tenantId, array $query): array
    {
        $v = new Validator($query);
        $from = $v->date('date') ?? (new DateTimeImmutable('today'))->format('Y-m-d');
        $to = $v->date('date_to') ?? $from;
        $staffId = $v->int('staff_id', min: 1);
        $status = $v->in('status', self::STATUSES);

        if ($to < $from) {
            $v->addError('date_to', 'Debe ser igual o posterior a la fecha inicial.');
        } elseif ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > self::MAX_RANGE_DAYS) {
            $v->addError('date_to', 'El rango máximo es de ' . self::MAX_RANGE_DAYS . ' días.');
        }
        $v->validate();

        $this->appointments->syncTimeStatuses($tenantId);

        return [
            'appointments' => array_map($this->withLabel(...), $this->appointments->list($tenantId, $from, $to, $staffId, $status)),
            'summary'      => $this->appointments->summary($tenantId, $from, $to, $staffId),
            'filters'      => ['date' => $from, 'date_to' => $to, 'staff_id' => $staffId, 'status' => $status],
        ];
    }

    /** @return array<string, mixed> */
    public function get(int $tenantId, int $id, bool $sync = true): array
    {
        if ($sync) {
            $this->appointments->syncTimeStatuses($tenantId);
        }

        $appointment = $this->appointments->find($tenantId, $id);
        if ($appointment === null) {
            throw new NotFoundException('La cita no existe.');
        }

        return $this->withLabel($appointment);
    }

    /**
     * Reserva desde el portal público. Devuelve un comprobante sin datos internos.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createPublic(int $tenantId, array $input): array
    {
        $a = $this->create($tenantId, $input, isAdmin: false);
        $autoConfirmed = $a['status'] === 'confirmed';

        if ($autoConfirmed) {
            $this->notifications->notifyConfirmed($tenantId, $a);
        }

        return [
            'id'             => $a['id'],
            'code'           => sprintf('C-%06d', $a['id']),
            'status'         => $a['status'],
            'status_label'   => $a['status_label'],
            'auto_confirmed' => $autoConfirmed,
            'tracking_token' => $this->notifications->issueTrackingToken($tenantId, (int) $a['id'], (int) $a['client_id']),
            'date'           => $a['appointment_date'],
            'start_time'     => $a['start_time'],
            'end_time'       => $a['end_time'],
            'total_price'    => $a['total_price'],
            'deposit_amount' => $a['deposit_amount'],
            'payment_status' => $a['payment_status'],
            'requires_payment' => ($a['payment_status'] === 'pending' && $a['deposit_amount'] > 0),
            'client_notes'   => $a['client_notes'],
            'service'        => ['id' => $a['service_id'], 'name' => $a['service_name']],
            'staff'          => ['id' => $a['staff_id'], 'name' => $a['staff_name'], 'avatar_url' => $a['staff_avatar_url']],
            'client'         => ['name' => $a['client_name'], 'phone' => $a['client_phone'], 'email' => $a['client_email']],
        ];
    }

    /**
     * Cita manual desde el panel. Permite client_id existente, estado inicial
     * y (opcional) ignorar el horario laboral para registrar atenciones fuera de turno.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createManual(int $tenantId, array $input): array
    {
        return $this->create($tenantId, $input, isAdmin: true);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function changeStatus(int $tenantId, int $id, array $input): array
    {
        $v = new Validator($input);
        $to = $v->in('status', self::STATUSES, required: true);
        $v->validate();

        $this->appointments->syncTimeStatuses($tenantId);
        $previousStatus = null;

        $this->transaction->run(function () use ($tenantId, $id, $to, &$previousStatus): void {
            $appointment = $this->get($tenantId, $id, sync: false);
            $from = $appointment['status'];
            $previousStatus = $from;

            if ($from === $to) {
                return;
            }

            if (!in_array($to, self::TRANSITIONS[$from], true)) {
                throw new ConflictException(
                    sprintf('No se puede cambiar una cita "%s" a "%s".', self::STATUS_LABELS[$from], self::STATUS_LABELS[$to]),
                    'INVALID_TRANSITION',
                    ['from' => $from, 'to' => $to, 'allowed' => self::TRANSITIONS[$from]],
                );
            }

            // No permitir reactivar una cita cancelada cuyo horario ya terminó.
            if ($from === 'cancelled' && in_array($to, self::BLOCKING, true)) {
                $endAt = new DateTimeImmutable("{$appointment['appointment_date']} {$appointment['end_time']}:00");
                if ($endAt <= new DateTimeImmutable('now')) {
                    throw new ConflictException(
                        'No se puede reactivar una cita cuyo horario ya terminó.',
                        'INVALID_TRANSITION',
                        ['from' => $from, 'to' => $to],
                    );
                }
            }

            // Reactivar una cita que había liberado su horario: el hueco pudo ocuparse.
            if (!in_array($from, self::BLOCKING, true) && in_array($to, self::BLOCKING, true)) {
                $this->staff->lockForBooking($tenantId, $appointment['staff_id']);
                $blockEnd = $appointment['blocked_until'];
                if ($this->appointments->hasOverlap($tenantId, $appointment['staff_id'], $appointment['appointment_date'], $appointment['start_time'], $blockEnd, $id)) {
                    throw new ConflictException('Ese horario ya fue ocupado por otra cita.', 'SLOT_TAKEN');
                }
            }

            $this->appointments->updateStatus($tenantId, $id, $to);

            if ($to === 'no_show') {
                $this->clients->incrementNoShow($tenantId, $appointment['client_id']);
            } elseif ($from === 'no_show') {
                $this->clients->decrementNoShow($tenantId, $appointment['client_id']);
            }
        });

        $updated = $this->get($tenantId, $id, sync: false);

        if ($previousStatus !== null && $previousStatus !== $to) {
            if ($to === 'confirmed') {
                $this->notifications->notifyConfirmed($tenantId, $updated);
            } elseif ($to === 'cancelled' && in_array($previousStatus, ['pending', 'confirmed'], true)) {
                $this->notifications->notifyCancelled($tenantId, $updated);
            }
        }

        return $updated;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function create(int $tenantId, array $input, bool $isAdmin): array
    {
        // 1. Validación de entrada ------------------------------------------------
        $v = new Validator($input);
        $serviceId = $v->int('service_id', required: true, min: 1);
        $staffId = $v->int('staff_id', min: 1);
        $date = $v->date('date', required: true);
        $startTime = $v->time('start_time', required: true);
        $notes = $v->string('client_notes', max: 500);
        $clientEmail = $v->email('client_email');

        $clientId = $isAdmin ? $v->int('client_id', min: 1) : null;
        $clientName = $clientPhone = null;
        if ($clientId === null) {
            $clientName = $v->string('client_name', required: true, max: 120, min: 2);
            $clientPhone = $v->phone('client_phone', required: true, countryCode: $this->policy->countryCode);
        }

        $tenant = null;
        if ($isAdmin) {
            $status = $v->in('status', self::BLOCKING) ?? 'confirmed';
        } else {
            $tenant = $this->tenants->findById($tenantId);
            $requiresDeposit = !empty($tenant['deposit_enabled']) && !empty($tenant['mp_public_key']);
            $status = (!$requiresDeposit && !empty($tenant['auto_confirm_appointments'])) ? 'confirmed' : 'pending';
        }
        $ignoreSchedule = $isAdmin && $v->bool('ignore_schedule');
        if ($ignoreSchedule && $staffId === null) {
            $v->addError('staff_id', 'Selecciona un especialista para agendar fuera de horario.');
        }
        $v->validate();

        // 2. Reglas de negocio previas --------------------------------------------
        $service = $this->services->find($tenantId, $serviceId);
        if ($service === null || !$service['is_active']) {
            throw new NotFoundException('El servicio no existe o no está disponible.');
        }

        if ($clientId !== null && $this->clients->find($tenantId, $clientId) === null) {
            throw new NotFoundException('El cliente no existe.');
        }

        $start = Time::toMinutes($startTime);
        $end = $start + $service['duration_minutes'];
        $blockEnd = $end + $service['buffer_minutes'];

        if ($blockEnd > Time::DAY_MINUTES) {
            throw new ValidationException(['start_time' => 'El servicio terminaría después de la medianoche.']);
        }

        if (!$isAdmin) {
            $this->availability->assertBookableDate($date);
            $closure = $this->availability->activeClosure($tenantId);
            $normalEarliest = $this->availability->earliestStart($date);
            $effectiveEarliest = $this->availability->effectiveEarliestStart($tenantId, $date, $closure);

            if ($effectiveEarliest === null || ($start < $effectiveEarliest && $start >= $normalEarliest)) {
                throw new ConflictException(
                    "El local se encuentra cerrado temporalmente. El servicio se reanuda el {$closure['date']} a las {$closure['time']}. Puedes agendar a partir de ese horario.",
                    'BUSINESS_CLOSED',
                    ['closure' => $closure],
                );
            }

            if ($start < $normalEarliest) {
                throw new ValidationException([
                    'start_time' => "Reserva con al menos {$this->policy->minNoticeMinutes} minutos de anticipación.",
                ]);
            }
        }

        // "Cualquier especialista": candidatos libres en ese bloque, menos cargado primero.
        $candidates = $staffId !== null
            ? [$staffId]
            : $this->availability->staffFreeAt($tenantId, $date, $start, $blockEnd, array_column($this->staff->all($tenantId, true), 'id'));

        if ($candidates === []) {
            throw new ConflictException('Ya no hay disponibilidad en ese horario. Elige otro.', 'SLOT_UNAVAILABLE');
        }

        // 3. Transacción anti doble-reserva ----------------------------------------
        $explicit = $staffId !== null;
        $dayOfWeek = AvailabilityService::dayOfWeek($date);

        $depositAmount = 0.0;
        $paymentStatus = 'unpaid';
        if (!$isAdmin && $tenant !== null && !empty($tenant['deposit_enabled']) && !empty($tenant['mp_public_key']) && (float) $service['price'] > 0) {
            $pct = max(10, min(100, (int) ($tenant['deposit_percent'] ?? 50)));
            $depositAmount = round(((float) $service['price']) * ($pct / 100), 2);
            $paymentStatus = 'pending';
        }

        $appointmentId = $this->transaction->run(function () use (
            $tenantId, $candidates, $explicit, $ignoreSchedule, $dayOfWeek, $date, $start, $end, $blockEnd,
            $service, $status, $notes, $clientEmail, $depositAmount, $paymentStatus, $clientId, $clientName, $clientPhone,
        ): int {
            foreach ($candidates as $candidateId) {
                $member = $this->staff->lockForBooking($tenantId, $candidateId);
                if ($member === null || !$member['is_active']) {
                    if ($explicit) {
                        throw new NotFoundException('El especialista no existe o no está disponible.');
                    }
                    continue;
                }

                $schedule = $this->availability->effectiveScheduleForStaffDay($tenantId, $member, $dayOfWeek);
                if (!$ignoreSchedule && !$this->availability->fitsSchedule($schedule, $start, $blockEnd)) {
                    if ($explicit) {
                        throw new ConflictException('El horario está fuera del turno laboral o cae en el descanso.', 'OUTSIDE_SCHEDULE');
                    }
                    continue;
                }

                $overlap = $this->appointments->hasOverlap(
                    $tenantId, $candidateId, $date, Time::fromMinutes($start) . ':00', Time::fromMinutes($blockEnd) . ':00',
                );
                if ($overlap) {
                    if ($explicit) {
                        throw new ConflictException('Ese horario acaba de ser reservado. Elige otro.', 'SLOT_TAKEN');
                    }
                    continue;
                }

                return $this->appointments->create($tenantId, [
                    'client_id'        => $clientId ?? $this->clients->upsertByPhone($tenantId, $clientName, $clientPhone),
                    'staff_id'         => $candidateId,
                    'service_id'       => $service['id'],
                    'appointment_date' => $date,
                    'start_time'       => Time::fromMinutes($start),
                    'end_time'         => Time::fromMinutes($end),
                    'buffer_minutes'   => $service['buffer_minutes'], // snapshot
                    'total_price'      => $service['price'],          // snapshot
                    'status'           => $status,
                    'client_notes'     => $notes,
                    'client_email'     => $clientEmail,
                    'payment_status'   => $paymentStatus,
                    'deposit_amount'   => $depositAmount,
                ]);
            }

            throw new ConflictException('Ya no hay disponibilidad en ese horario. Elige otro.', 'SLOT_UNAVAILABLE');
        });

        return $this->get($tenantId, $appointmentId);
    }

    /**
     * @param array<string, mixed> $appointment
     * @return array<string, mixed>
     */
    private function withLabel(array $appointment): array
    {
        $appointment['status_label'] = self::STATUS_LABELS[$appointment['status']] ?? $appointment['status'];

        return $appointment;
    }
}
