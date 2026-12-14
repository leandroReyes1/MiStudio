<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Repositories\AppointmentRepository;
use App\Repositories\ClientRepository;
use App\Repositories\LoyaltyRepository;
use App\Repositories\MembershipRepository;
use App\Repositories\OrderRepository;
use App\Support\BookingPolicy;
use App\Support\Validator;

/** Directorio de clientes y ficha técnica. */
final class ClientService
{
    private const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly ClientRepository $clients,
        private readonly AppointmentRepository $appointments,
        private readonly BookingPolicy $policy,
        private readonly ?LoyaltyRepository $loyalty = null,
        private readonly ?MembershipRepository $memberships = null,
        private readonly ?OrderRepository $orders = null,
    ) {
    }

    /**
     * @param array<string, mixed> $query q, page, per_page
     * @return array{clients: list<array<string, mixed>>, meta: array<string, int|string|null>}
     */
    public function list(int $tenantId, array $query): array
    {
        $v = new Validator($query);
        $q = $v->string('q', max: 100);
        $page = $v->int('page', min: 1) ?? 1;
        $perPage = $v->int('per_page', min: 1, max: self::MAX_PER_PAGE) ?? 25;
        $v->validate();

        $total = $this->clients->count($tenantId, $q);

        return [
            'clients' => $this->clients->search($tenantId, $q, $perPage, ($page - 1) * $perPage),
            'meta'    => [
                'q'         => $q,
                'page'      => $page,
                'per_page'  => $perPage,
                'total'     => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /** @return array<string, mixed> Ficha + expediente integral (citas, lealtad, membresías y pedidos). */
    public function get(int $tenantId, int $id): array
    {
        $client = $this->clients->find($tenantId, $id) ?? throw new NotFoundException('El cliente no existe.');
        $client['appointments'] = array_map(static fn (array $a): array => [
            'id'                   => $a['id'],
            'appointment_date'     => $a['appointment_date'],
            'start_time'           => $a['start_time'],
            'end_time'             => $a['end_time'],
            'status'               => $a['status'],
            'status_label'         => AppointmentService::STATUS_LABELS[$a['status']] ?? $a['status'],
            'service_name'         => $a['service_name'],
            'staff_name'           => $a['staff_name'],
            'total_price'          => $a['total_price'],
            'payment_status'       => $a['payment_status'] ?? 'unpaid',
            'payment_method'       => $a['payment_method'] ?? null,
            'is_retouch'           => (bool) ($a['is_retouch'] ?? false),
            'client_membership_id' => $a['client_membership_id'] ?? null,
        ], $this->appointments->forClient($tenantId, $id, 50));

        $client['memberships'] = $this->memberships !== null
            ? $this->memberships->listForClient($tenantId, $id)
            : [];
        $client['loyalty_cards'] = $this->loyalty !== null
            ? $this->loyalty->progressSummaryForClient($tenantId, $id)
            : [];
        $client['loyalty_events'] = $this->loyalty !== null
            ? $this->loyalty->eventsForClient($tenantId, $id, 50)
            : [];
        $client['orders'] = $this->orders !== null
            ? $this->orders->listByClient($tenantId, $id, 30)
            : [];

        return $client;
    }

    /**
     * Actualización parcial de nombre, teléfono y notas técnicas.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $tenantId, int $id, array $input): array
    {
        $current = $this->clients->find($tenantId, $id) ?? throw new NotFoundException('El cliente no existe.');
        $merged = array_merge($current, array_intersect_key($input, array_flip(['name', 'phone', 'technical_notes'])));

        $v = new Validator($merged);
        $data = [
            'name'            => $v->string('name', required: true, max: 120, min: 2),
            'phone'           => $v->phone('phone', required: true, countryCode: $this->policy->countryCode),
            'technical_notes' => $v->string('technical_notes', max: 5000),
        ];
        $v->validate();

        $owner = $this->clients->findByPhone($tenantId, $data['phone']);
        if ($owner !== null && $owner['id'] !== $id) {
            throw new ConflictException('Ese teléfono ya pertenece a otro cliente.', 'PHONE_TAKEN', ['client_id' => $owner['id']]);
        }

        $this->clients->update($tenantId, $id, $data);

        return $this->get($tenantId, $id);
    }
}
