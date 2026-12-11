<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ClientRepository;
use App\Repositories\MembershipRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\TenantRepository;
use App\Support\Crypto;
use App\Support\Validator;
use DateTimeImmutable;

/** Gestión de Membresías (paquetes prepagados de sesiones), compra vía Mercado Pago y reserva con créditos. */
final class MembershipService
{
    public function __construct(
        private readonly MembershipRepository $memberships,
        private readonly ServiceRepository $services,
        private readonly ClientRepository $clients,
        private readonly TenantRepository $tenants,
        private readonly PaymentRepository $payments,
        private readonly MercadoPagoClient $mp,
        private readonly Crypto $crypto,
        private readonly AppointmentService $appointments,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(int $tenantId, bool $onlyActive = false): array
    {
        return $this->memberships->all($tenantId, $onlyActive);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function create(int $tenantId, array $input): array
    {
        $data = $this->validatePlan($tenantId, $input);
        $id = $this->memberships->create($tenantId, $data);

        return $this->memberships->find($tenantId, $id) ?? throw new NotFoundException('Membresía no encontrada.');
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function update(int $tenantId, int $id, array $input): array
    {
        $current = $this->memberships->find($tenantId, $id)
            ?? throw new NotFoundException('La membresía no existe.');
        $data = $this->validatePlan($tenantId, array_merge($current, $input));
        $this->memberships->update($tenantId, $id, $data);

        return $this->memberships->find($tenantId, $id) ?? $current;
    }

    /** @return array{deleted: bool} */
    public function delete(int $tenantId, int $id): array
    {
        $this->memberships->find($tenantId, $id) ?? throw new NotFoundException('La membresía no existe.');

        return ['deleted' => $this->memberships->delete($tenantId, $id)];
    }

    /** @return list<array<string, mixed>> */
    public function listForClient(int $tenantId, int $clientId): array
    {
        return $this->memberships->listForClient($tenantId, $clientId);
    }

    /** Inicia orden pendiente de compra de membresía para el cliente autenticado. @return array<string, mixed> */
    public function initiatePurchase(int $tenantId, int $clientId, int $membershipId): array
    {
        $plan = $this->memberships->find($tenantId, $membershipId);
        if ($plan === null || !$plan['is_active']) {
            throw new NotFoundException('La membresía no existe o no está disponible.');
        }

        $tenant = $this->tenants->findById($tenantId);
        if ($tenant === null || empty($tenant['mp_connected_at']) || empty($tenant['mp_public_key'])) {
            throw new ConflictException('Este estudio aún no tiene habilitado el pago en línea con Mercado Pago para comprar membresías.', 'MP_NOT_CONNECTED');
        }

        $now = new DateTimeImmutable('now');
        $expiresAt = $now->modify('+' . (int) $plan['validity_days'] . ' days');

        $cmId = $this->memberships->createClientMembership($tenantId, [
            'membership_id'   => (int) $plan['id'],
            'client_id'       => $clientId,
            'service_id'      => (int) $plan['service_id'],
            'membership_name' => (string) $plan['name'],
            'sessions_total'  => (int) $plan['sessions_count'],
            'sessions_used'   => 0,
            'price_paid'      => (float) $plan['price'],
            'payment_status'  => 'pending',
            'starts_at'       => $now->format('Y-m-d H:i:s'),
            'expires_at'      => $expiresAt->format('Y-m-d H:i:s'),
            'status'          => 'pending',
        ]);

        return $this->memberships->findClientMembership($tenantId, $cmId)
            ?? throw new NotFoundException('No se pudo preparar la compra de la membresía.');
    }

    /** Cobra la membresía usando las credenciales OAuth de Mercado Pago del estudio. @param array<string, mixed> $input @return array<string, mixed> */
    public function payWithMercadoPago(int $tenantId, int $clientId, int $clientMembershipId, array $input): array
    {
        $cm = $this->memberships->findClientMembership($tenantId, $clientMembershipId);
        if ($cm === null || (int) $cm['client_id'] !== $clientId) {
            throw new NotFoundException('La compra de membresía no existe.');
        }
        if ($cm['payment_status'] === 'paid') {
            throw new ConflictException('Esta membresía ya fue pagada y activada.', 'ALREADY_PAID');
        }

        $plan = $this->memberships->find($tenantId, (int) $cm['membership_id']);
        $validityDays = $plan !== null ? (int) $plan['validity_days'] : 30;

        $creds = $this->tenants->findMpCredentials($tenantId);
        if ($creds === null || empty($creds['mp_access_token_enc'])) {
            throw new AppException('Este estudio no tiene cuenta de Mercado Pago conectada.', 409, 'MP_NOT_CONNECTED');
        }
        $accessToken = $this->crypto->decrypt((string) $creds['mp_access_token_enc']);

        $v = new Validator($input);
        $token = $v->string('token', required: true, min: 6, max: 160);
        $paymentMethodId = $v->string('payment_method_id', required: true, min: 2, max: 50);
        $installments = $v->int('installments', min: 1, max: 48) ?? 1;
        $issuerId = $v->string('issuer_id', max: 40);
        $v->validate();

        $amount = round((float) $cm['price_paid'], 2);
        $feePct = $this->mp->marketplaceFeePct();
        $fee = $feePct > 0 ? round($amount * ($feePct / 100), 2) : 0.0;
        $payerEmail = trim((string) ($input['payer_email'] ?? $cm['client_email'] ?? ''));
        if ($payerEmail === '' || filter_var($payerEmail, FILTER_VALIDATE_EMAIL) === false) {
            $payerEmail = "membresia{$clientMembershipId}@mistudio.style";
        }

        $payload = [
            'transaction_amount' => $amount,
            'token'              => $token,
            'description'        => sprintf('Membresía %s (%d sesiones) · %s', $cm['membership_name'], $cm['sessions_total'], $creds['name']),
            'installments'       => $installments,
            'payment_method_id'  => $paymentMethodId,
            'external_reference' => "membership:{$tenantId}:{$clientMembershipId}",
            'payer'              => ['email' => $this->mp->resolvePayerEmail($payerEmail)],
        ];
        if ($issuerId !== null) {
            $payload['issuer_id'] = $issuerId;
        }
        if ($fee > 0) {
            $payload['application_fee'] = $fee;
        }
        if ($this->mp->webhookUrl() !== '' && str_starts_with($this->mp->webhookUrl(), 'https://')) {
            $payload['notification_url'] = $this->mp->webhookUrl();
        }

        $deviceId = isset($input['device_id']) && is_string($input['device_id']) && trim($input['device_id']) !== ''
            ? trim($input['device_id'])
            : null;
        $extraHeaders = $deviceId !== null ? ['X-meli-session-id: ' . $deviceId] : [];

        $mpRes = $this->mp->createPayment(
            $payload,
            $accessToken,
            "memb-{$tenantId}-{$clientMembershipId}-" . substr(sha1((string) $token), 0, 10),
            $extraHeaders,
        );
        $mpId = (string) ($mpRes['id'] ?? '');
        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));
        $mpDetail = isset($mpRes['status_detail']) ? (string) $mpRes['status_detail'] : null;

        $this->payments->record([
            'tenant_id'       => $tenantId,
            'kind'            => 'membership',
            'reference_id'    => $clientMembershipId,
            'mp_payment_id'   => $mpId !== '' ? $mpId : null,
            'payment_method'  => $paymentMethodId,
            'amount'          => $amount,
            'marketplace_fee' => $fee,
            'status'          => $mpStatus,
            'raw_payload'     => (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        if ($mpStatus === 'approved') {
            $now = new DateTimeImmutable('now');
            $exp = $now->modify("+{$validityDays} days");
            $this->memberships->activateClientMembership(
                $tenantId,
                $clientMembershipId,
                $mpId !== '' ? $mpId : null,
                $now->format('Y-m-d H:i:s'),
                $exp->format('Y-m-d H:i:s'),
            );
        }

        return [
            'payment_id'     => $mpId,
            'status'         => $mpStatus,
            'status_detail'  => $mpDetail,
            'status_message' => $mpStatus === 'approved'
                ? '¡Membresía activada! Ya puedes agendar tus sesiones sin costo adicional.'
                : ($mpStatus === 'rejected' ? 'Pago rechazado por el banco o Mercado Pago. Intenta con otra tarjeta.' : 'Pago en validación.'),
            'membership'     => $this->memberships->findClientMembership($tenantId, $clientMembershipId),
        ];
    }

    /**
     * Agenda 1 o varias sesiones a la vez usando los créditos de una membresía activa (sin cobro adicional).
     *
     * @param array<string, mixed> $input sessions: list<{date: string, start_time: string, staff_id?: int|null}>, client_notes?: string
     * @return array<string, mixed>
     */
    public function bookSessions(int $tenantId, int $clientId, int $clientMembershipId, array $input): array
    {
        $this->memberships->syncExpired($tenantId);
        $cm = $this->memberships->findClientMembership($tenantId, $clientMembershipId);
        if ($cm === null || (int) $cm['client_id'] !== $clientId) {
            throw new NotFoundException('La membresía no existe.');
        }
        if ($cm['status'] !== 'active' || $cm['payment_status'] !== 'paid') {
            throw new ConflictException('Esta membresía no está activa o ya venció.', 'MEMBERSHIP_INACTIVE');
        }

        $sessions = $input['sessions'] ?? null;
        if (!is_array($sessions) || $sessions === []) {
            throw new ValidationException(['sessions' => 'Selecciona al menos una fecha y hora para agendar.']);
        }
        if (count($sessions) > (int) $cm['sessions_remaining']) {
            throw new ConflictException(
                sprintf('Solo te quedan %d sesión(es) disponible(s) en esta membresía.', (int) $cm['sessions_remaining']),
                'INSUFFICIENT_CREDITS',
            );
        }

        $expiresDate = substr((string) $cm['expires_at'], 0, 10);
        $client = $this->clients->find($tenantId, $clientId);
        if ($client === null) {
            throw new NotFoundException('Tu ficha de cliente no existe.');
        }

        $created = [];
        foreach ($sessions as $idx => $slot) {
            if (!is_array($slot)) {
                throw new ValidationException(["sessions.{$idx}" => 'Formato de sesión inválido.']);
            }
            $date = trim((string) ($slot['date'] ?? ''));
            $startTime = trim((string) ($slot['start_time'] ?? ''));
            if ($date > $expiresDate) {
                throw new ValidationException([
                    'sessions' => sprintf('La fecha %s excede la vigencia de tu membresía (%s).', $date, $expiresDate),
                ]);
            }

            $booked = $this->appointments->createPublic($tenantId, [
                'service_id'           => (int) $cm['service_id'],
                'staff_id'             => isset($slot['staff_id']) && $slot['staff_id'] !== '' ? (int) $slot['staff_id'] : null,
                'date'                 => $date,
                'start_time'           => $startTime,
                'client_name'          => (string) $client['name'],
                'client_phone'         => (string) $client['phone'],
                'client_email'         => $client['email'] ?? null,
                'client_notes'         => isset($input['client_notes']) ? (string) $input['client_notes'] : null,
                'client_membership_id' => $clientMembershipId,
            ]);
            $created[] = $booked;
        }

        return [
            'appointments' => $created,
            'membership'   => $this->memberships->findClientMembership($tenantId, $clientMembershipId),
        ];
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function validatePlan(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $serviceId = $v->int('service_id', required: true, min: 1);
        $name = $v->string('name', required: true, min: 2, max: 140);
        $description = $v->string('description', max: 500);
        $sessionsCount = $v->int('sessions_count', required: true, min: 1, max: 100);
        $price = $v->decimal('price', required: true, min: 1, max: 99999999.99);
        $validityDays = $v->int('validity_days', required: true, min: 1, max: 365);
        $isActive = $v->bool('is_active', default: true);
        $v->validate();

        if ($this->services->find($tenantId, (int) $serviceId) === null) {
            throw new ValidationException(['service_id' => 'El servicio seleccionado no existe.']);
        }

        return [
            'service_id'     => $serviceId,
            'name'           => $name,
            'description'    => $description,
            'sessions_count' => $sessionsCount,
            'price'          => $price,
            'validity_days'  => $validityDays,
            'is_active'      => $isActive ? 1 : 0,
        ];
    }
}
