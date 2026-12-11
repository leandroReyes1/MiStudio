<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AppointmentRepository;
use App\Repositories\ClientRepository;
use App\Repositories\MembershipRepository;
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
        private readonly ?MembershipRepository $memberships = null,
        private readonly ?LoyaltyService $loyalty = null,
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
            'is_retouch'     => (bool) ($a['is_retouch'] ?? false),
            'total_price'          => $a['total_price'],
            'deposit_amount'       => $a['deposit_amount'],
            'payment_status'       => $a['payment_status'],
            'payment_method'       => $a['payment_method'] ?? null,
            'client_membership_id' => $a['client_membership_id'] ?? null,
            'payment_due_at'       => $a['payment_due_at'] ?? null,
            'requires_payment'     => ($a['payment_status'] === 'pending' && $a['deposit_amount'] > 0),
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

            if ($to === 'cancelled' && !empty($appointment['client_membership_id']) && $this->memberships !== null) {
                $this->memberships->refundSession($tenantId, (int) $appointment['client_membership_id']);
            }
        });

        $updated = $this->get($tenantId, $id, sync: false);

        if ($previousStatus !== null && $previousStatus !== $to) {
            if ($to === 'confirmed') {
                $this->notifications->notifyConfirmed($tenantId, $updated);
            } elseif ($to === 'cancelled' && in_array($previousStatus, ['pending', 'confirmed'], true)) {
                $this->notifications->notifyCancelled($tenantId, $updated);
            } elseif ($to === 'completed' && $this->loyalty !== null) {
                $this->loyalty->awardAutoStampForAppointment($tenantId, $updated);
            }
        }

        return $updated;
    }

    /**
     * Reagenda una cita activa del cliente conservando su pago/anticipo sin perder su dinero.
     *
     * @param array<string, mixed> $input date, start_time, staff_id?
     * @return array<string, mixed>
     */
    public function rescheduleByClient(int $tenantId, int $clientId, int $appointmentId, array $input): array
    {
        $this->appointments->syncTimeStatuses($tenantId);
        $appt = $this->appointments->find($tenantId, $appointmentId);
        if ($appt === null || (int) $appt['client_id'] !== $clientId) {
            throw new NotFoundException('La cita no existe.');
        }
        if (!in_array($appt['status'], ['pending', 'confirmed'], true)) {
            throw new ConflictException('Esta cita ya no puede reagendarse.', 'INVALID_TRANSITION');
        }
        $currentAt = new DateTimeImmutable("{$appt['appointment_date']} {$appt['start_time']}:00");
        if ($currentAt <= new DateTimeImmutable('now')) {
            throw new ConflictException('No se puede reagendar una cita que ya inició o pasó.', 'PAST_APPOINTMENT');
        }

        $v = new Validator($input);
        $date = $v->date('date', required: true);
        $startTime = $v->time('start_time', required: true);
        $staffId = $v->int('staff_id', min: 1);
        $v->validate();

        $service = $this->services->find($tenantId, (int) $appt['service_id']);
        if ($service === null) {
            throw new NotFoundException('El servicio de esta cita ya no existe.');
        }

        $start = Time::toMinutes($startTime);
        $end = $start + $service['duration_minutes'];
        $blockEnd = $end + $service['buffer_minutes'];
        if ($blockEnd > Time::DAY_MINUTES) {
            throw new ValidationException(['start_time' => 'El servicio terminaría después de la medianoche.']);
        }

        $this->availability->assertBookableDate($date);
        $closure = $this->availability->activeClosure($tenantId);
        $normalEarliest = $this->availability->earliestStart($date);
        $effectiveEarliest = $this->availability->effectiveEarliestStart($tenantId, $date, $closure);
        if ($effectiveEarliest === null || ($start < $effectiveEarliest && $start >= $normalEarliest)) {
            throw new ConflictException(
                "El local se encuentra cerrado temporalmente. El servicio se reanuda el {$closure['date']} a las {$closure['time']}.",
                'BUSINESS_CLOSED',
                ['closure' => $closure],
            );
        }
        if ($start < $normalEarliest) {
            throw new ValidationException([
                'start_time' => "Reagenda con al menos {$this->policy->minNoticeMinutes} minutos de anticipación.",
            ]);
        }

        $candidates = $staffId !== null
            ? [$staffId]
            : $this->availability->staffFreeAt($tenantId, $date, $start, $blockEnd, array_column($this->staff->all($tenantId, true), 'id'));
        if ($candidates === []) {
            throw new ConflictException('Ya no hay disponibilidad en ese horario. Elige otro.', 'SLOT_UNAVAILABLE');
        }

        $paymentDueAt = null;
        if (!empty($appt['is_retouch']) && in_array($appt['payment_status'] ?? 'unpaid', ['unpaid', 'pending'], true)) {
            $tenant = $this->tenants->findById($tenantId);
            $daysBefore = max(0, min(30, (int) ($tenant['retouch_payment_days_before'] ?? 1)));
            $paymentDueAt = self::computeRetouchDueAt($date, Time::fromMinutes($start), $daysBefore);
        }

        $explicit = $staffId !== null;
        $dayOfWeek = AvailabilityService::dayOfWeek($date);

        $this->transaction->run(function () use (
            $tenantId, $appointmentId, $candidates, $explicit, $dayOfWeek, $date, $start, $end, $blockEnd, $paymentDueAt,
        ): void {
            foreach ($candidates as $candidateId) {
                $member = $this->staff->lockForBooking($tenantId, $candidateId);
                if ($member === null || !$member['is_active']) {
                    if ($explicit) {
                        throw new NotFoundException('El especialista no existe o no está disponible.');
                    }
                    continue;
                }
                $schedule = $this->availability->effectiveScheduleForStaffDay($tenantId, $member, $dayOfWeek);
                if (!$this->availability->fitsSchedule($schedule, $start, $blockEnd)) {
                    if ($explicit) {
                        throw new ConflictException('El horario está fuera del turno laboral o cae en el descanso.', 'OUTSIDE_SCHEDULE');
                    }
                    continue;
                }
                $overlap = $this->appointments->hasOverlap(
                    $tenantId, $candidateId, $date, Time::fromMinutes($start) . ':00', Time::fromMinutes($blockEnd) . ':00', $appointmentId,
                );
                if ($overlap) {
                    if ($explicit) {
                        throw new ConflictException('Ese horario acaba de ser reservado. Elige otro.', 'SLOT_TAKEN');
                    }
                    continue;
                }

                $this->appointments->reschedule(
                    $tenantId,
                    $appointmentId,
                    $date,
                    Time::fromMinutes($start),
                    Time::fromMinutes($end),
                    $candidateId,
                    $paymentDueAt,
                );

                return;
            }

            throw new ConflictException('Ya no hay disponibilidad en ese horario. Elige otro.', 'SLOT_UNAVAILABLE');
        });

        $updated = $this->get($tenantId, $appointmentId, sync: false);
        $this->notifications->notifyRescheduled($tenantId, $updated);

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
        $isRetouch = $v->bool('is_retouch', default: false);
        $clientMembershipId = !$isAdmin ? $v->int('client_membership_id', min: 1) : null;
        $paymentChoice = !$isAdmin ? ($v->in('payment_choice', ['online_card', 'cash_on_site', 'transfer_on_site']) ?? 'online_card') : null;
        $customPrice = ($isAdmin && isset($input['custom_price']) && $input['custom_price'] !== '')
            ? $v->decimal('custom_price', required: false, min: 0, max: 99999999.99)
            : null;
        $paymentMode = $isAdmin ? ($v->in('payment_mode', ['paid', 'unpaid']) ?? 'paid') : null;
        $manualPaymentMethod = $isAdmin ? $v->in('payment_method', ['external', 'transfer', 'unpaid']) : null;

        $clientId = $isAdmin ? $v->int('client_id', min: 1) : null;
        $clientName = $clientPhone = null;
        if ($clientId === null) {
            $clientName = $v->string('client_name', required: true, max: 120, min: 2);
            $clientPhone = $v->phone('client_phone', required: true, countryCode: $this->policy->countryCode);
        }

        $tenant = $this->tenants->findById($tenantId);
        $acceptOnlineCard = !empty($tenant['mp_public_key']) && !empty($tenant['mp_connected_at'])
            && (array_key_exists('accept_online_card', $tenant) ? !empty($tenant['accept_online_card']) : true);
        $acceptCash = !empty($tenant['accept_cash']);
        $acceptTransfer = !empty($tenant['accept_transfer']);

        if ($isAdmin) {
            $status = $v->in('status', self::BLOCKING) ?? 'confirmed';
        } else {
            if ($clientMembershipId !== null) {
                $status = 'confirmed';
            } elseif ($paymentChoice === 'cash_on_site') {
                if (!$acceptCash) {
                    throw new ValidationException(['payment_choice' => 'El pago en efectivo en sucursal no está habilitado en este estudio.']);
                }
                $status = !empty($tenant['auto_confirm_appointments']) ? 'confirmed' : 'pending';
            } elseif ($paymentChoice === 'transfer_on_site') {
                if (!$acceptTransfer) {
                    throw new ValidationException(['payment_choice' => 'El pago por transferencia no está habilitado en este estudio.']);
                }
                $status = !empty($tenant['auto_confirm_appointments']) ? 'confirmed' : 'pending';
            } else {
                $requiresDeposit = $acceptOnlineCard && !empty($tenant['deposit_enabled']);
                $status = (!$requiresDeposit && !empty($tenant['auto_confirm_appointments'])) ? 'confirmed' : 'pending';
            }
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

        if ($isRetouch && !$isAdmin) {
            if (empty($tenant['enable_retouch'])) {
                throw new ValidationException(['is_retouch' => 'Los retoques no están habilitados en este estudio.']);
            }
            if ($service['retouch_price'] === null || (float) $service['retouch_price'] <= 0) {
                throw new ValidationException(['service_id' => 'Este servicio no tiene precio de retoque configurado.']);
            }
        }

        $effectivePrice = (float) $service['price'];
        if ($isRetouch) {
            if ($isAdmin && $customPrice !== null) {
                $effectivePrice = (float) $customPrice;
            } elseif ($service['retouch_price'] !== null) {
                $effectivePrice = (float) $service['retouch_price'];
            }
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
        $paymentMethod = null;
        $paymentDueAt = null;
        if ($isAdmin && $isRetouch) {
            if ($paymentMode === 'paid') {
                $status = 'confirmed';
                $paymentStatus = 'paid';
                $paymentMethod = ($manualPaymentMethod === 'transfer') ? 'transfer' : 'external';
                $depositAmount = $effectivePrice;
            } else {
                $status = 'pending';
                $paymentStatus = 'unpaid';
                if (!empty($tenant['deposit_enabled']) && !empty($tenant['mp_public_key']) && $effectivePrice > 0) {
                    $pct = max(10, min(100, (int) ($tenant['deposit_percent'] ?? 50)));
                    $depositAmount = round($effectivePrice * ($pct / 100), 2);
                } else {
                    $depositAmount = $effectivePrice;
                }
                $daysBefore = max(0, min(30, (int) ($tenant['retouch_payment_days_before'] ?? 1)));
                $paymentDueAt = self::computeRetouchDueAt($date, Time::fromMinutes($start), $daysBefore);
            }
        } elseif ($isAdmin && in_array($manualPaymentMethod, ['external', 'transfer'], true)) {
            $paymentStatus = 'paid';
            $paymentMethod = $manualPaymentMethod;
            $depositAmount = $effectivePrice;
        } elseif (!$isAdmin && $clientMembershipId !== null) {
            $status = 'confirmed';
            $paymentStatus = 'paid';
            $paymentMethod = 'membership';
            $depositAmount = 0.0;
            $effectivePrice = 0.0;
        } elseif (!$isAdmin && in_array($paymentChoice, ['cash_on_site', 'transfer_on_site'], true)) {
            $paymentStatus = 'unpaid';
            $paymentMethod = $paymentChoice;
            $depositAmount = 0.0;
        } elseif (!$isAdmin && $tenant !== null && $acceptOnlineCard && !empty($tenant['deposit_enabled']) && $effectivePrice > 0) {
            $pct = max(10, min(100, (int) ($tenant['deposit_percent'] ?? 50)));
            $depositAmount = round($effectivePrice * ($pct / 100), 2);
            $paymentStatus = 'pending';
            $paymentMethod = 'online_card';
        }

        $appointmentId = $this->transaction->run(function () use (
            $tenantId, $candidates, $explicit, $ignoreSchedule, $dayOfWeek, $date, $start, $end, $blockEnd,
            $service, $isRetouch, $clientMembershipId, $effectivePrice, $status, $notes, $clientEmail, $depositAmount, $paymentStatus, $paymentMethod, $paymentDueAt,
            $clientId, $clientName, $clientPhone,
        ): int {
            $resolvedClientId = $clientId ?? $this->clients->upsertByPhone($tenantId, $clientName, $clientPhone);

            if ($clientMembershipId !== null && $this->memberships !== null) {
                $cm = $this->memberships->findClientMembership($tenantId, $clientMembershipId);
                if (
                    $cm === null
                    || (int) $cm['client_id'] !== $resolvedClientId
                    || (int) $cm['service_id'] !== (int) $service['id']
                    || !$this->memberships->consumeSession($tenantId, $clientMembershipId)
                ) {
                    throw new ConflictException('No tienes sesiones disponibles en esa membresía para este servicio.', 'MEMBERSHIP_UNAVAILABLE');
                }
            }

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
                    'client_id'            => $resolvedClientId,
                    'staff_id'             => $candidateId,
                    'service_id'           => $service['id'],
                    'client_membership_id' => $clientMembershipId,
                    'is_retouch'           => $isRetouch ? 1 : 0,
                    'appointment_date'     => $date,
                    'start_time'           => Time::fromMinutes($start),
                    'end_time'             => Time::fromMinutes($end),
                    'buffer_minutes'       => $service['buffer_minutes'], // snapshot
                    'total_price'          => $effectivePrice,            // snapshot
                    'status'               => $status,
                    'client_notes'         => $notes,
                    'client_email'         => $clientEmail,
                    'payment_status'       => $paymentStatus,
                    'payment_method'       => $paymentMethod,
                    'deposit_amount'       => $depositAmount,
                    'payment_due_at'       => $paymentDueAt,
                ]);
            }

            throw new ConflictException('Ya no hay disponibilidad en ese horario. Elige otro.', 'SLOT_UNAVAILABLE');
        });

        $created = $this->get($tenantId, $appointmentId);
        if ($isAdmin && $isRetouch) {
            if ($paymentStatus === 'unpaid' && $paymentDueAt !== null) {
                $dueLabel = (new DateTimeImmutable($paymentDueAt))->format('d/m/Y');
                $this->notifications->notifyRetouchPaymentDue($tenantId, $created, $dueLabel);
            } elseif ($paymentStatus === 'paid') {
                $this->notifications->notifyConfirmed($tenantId, $created);
            }
        }

        return $created;
    }

    /** Calcula la fecha límite de pago de un retoque (N días antes a las 23:59:59, sin rebasar la hora de la cita). */
    private static function computeRetouchDueAt(string $date, string $startTime, int $daysBefore): string
    {
        $apptAt = new DateTimeImmutable("{$date} {$startTime}:00");
        if ($daysBefore <= 0) {
            return $apptAt->format('Y-m-d H:i:s');
        }
        $due = (new DateTimeImmutable("{$date} 23:59:59"))->modify("-{$daysBefore} days");
        if ($due > $apptAt) {
            $due = $apptAt;
        }

        return $due->format('Y-m-d H:i:s');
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
