<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\StaffRepository;
use App\Repositories\StaffScheduleRepository;
use App\Repositories\TenantRepository;
use App\Support\BookingPolicy;
use App\Support\ScheduleValidator;
use App\Support\SocialLink;
use App\Support\Transaction;
use App\Support\Validator;

/** Equipo del negocio, sus horarios semanales y su acceso operativo en ID · Access & Identity. */
final class StaffService
{
    public function __construct(
        private readonly StaffRepository $staff,
        private readonly StaffScheduleRepository $schedules,
        private readonly TenantRepository $tenants,
        private readonly IdAuthClient $idAuth,
        private readonly Transaction $transaction,
        private readonly BookingPolicy $policy,
        private readonly string $appUrl = '',
        private readonly string $basePath = '',
        private readonly bool $isDev = false,
        private readonly string $baseDomain = '',
        private readonly bool $useSubdomains = false,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function publicList(int $tenantId): array
    {
        return array_map(static fn (array $m): array => [
            'id'            => $m['id'],
            'name'          => $m['name'],
            'specialty'     => $m['specialty'],
            'avatar_url'    => $m['avatar_url'],
            'phone'         => $m['phone'],
            'instagram_url' => $m['instagram_url'],
            'facebook_url'  => $m['facebook_url'],
            'tiktok_url'    => $m['tiktok_url'],
            'x_url'         => $m['x_url'],
            'threads_url'   => $m['threads_url'],
        ], $this->staff->all($tenantId, onlyActive: true));
    }

    /** @return list<array<string, mixed>> Equipo completo con su semana laboral. */
    public function all(int $tenantId): array
    {
        $schedules = $this->schedules->groupedByStaff($tenantId);

        return array_map(static function (array $m) use ($schedules): array {
            $m['schedules'] = $schedules[$m['id']] ?? [];

            return $m;
        }, $this->staff->all($tenantId));
    }

    /** @return array<string, mixed> */
    public function get(int $tenantId, int $id): array
    {
        $member = $this->staff->find($tenantId, $id) ?? throw new NotFoundException('El especialista no existe.');
        $member['schedules'] = $this->schedules->forStaff($tenantId, $id);

        return $member;
    }

    /**
     * Acepta opcionalmente "schedules" y "use_business_schedule" para crear al miembro con su horario.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $tenantId, array $input): array
    {
        $hasSchedules = array_key_exists('schedules', $input);
        if (!array_key_exists('use_business_schedule', $input)) {
            $input['use_business_schedule'] = !$hasSchedules;
        }

        $data = $this->validate($input);
        $schedules = (!$data['use_business_schedule'] && $hasSchedules)
            ? ScheduleValidator::validate($input['schedules'])
            : null;

        $id = $this->transaction->run(function () use ($tenantId, $data, $schedules): int {
            $id = $this->staff->create($tenantId, $data);
            if ($schedules !== null) {
                $this->schedules->replaceForStaff($tenantId, $id, $schedules);
            }

            return $id;
        });

        return $this->get($tenantId, $id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $tenantId, int $id, array $input): array
    {
        $current = $this->get($tenantId, $id);
        $hasSchedules = array_key_exists('schedules', $input);
        $rawSchedules = $input['schedules'] ?? null;
        unset($current['schedules'], $input['schedules']);

        $data = $this->validate(array_merge($current, $input));
        $schedules = (!$data['use_business_schedule'] && $hasSchedules)
            ? ScheduleValidator::validate($rawSchedules)
            : null;

        $this->transaction->run(function () use ($tenantId, $id, $data, $schedules): void {
            $this->staff->update($tenantId, $id, $data);
            if ($schedules !== null) {
                $this->schedules->replaceForStaff($tenantId, $id, $schedules);
            }
        });

        return $this->get($tenantId, $id);
    }

    /** @return array{deleted: bool, deactivated: bool} */
    public function delete(int $tenantId, int $id): array
    {
        $member = $this->get($tenantId, $id);

        // Si el miembro tenía acceso en ID, revocamos todas sus sesiones al eliminarlo o desactivarlo
        if (!empty($member['auth_user_id']) && $this->idAuth->isConfigured()) {
            $this->idAuth->setUserStatus((string) $member['auth_user_id'], false);
        }

        if ($this->staff->hasAppointments($tenantId, $id)) {
            $this->staff->update($tenantId, $id, ['is_active' => false, 'auth_active' => false]);

            return ['deleted' => false, 'deactivated' => true];
        }

        // staff_schedules se elimina en cascada.
        return ['deleted' => $this->staff->delete($tenantId, $id), 'deactivated' => false];
    }

    /**
     * Crea (o vincula a un miembro existente) una cuenta Staff directamente desde Configuración,
     * aprovisionándola en ID con sus permisos granulares.
     *
     * @param array<string, mixed> $input { "staff_id"?: int, "name"?: string, "email": string, "permissions"?: list<string> }
     * @return array<string, mixed>
     */
    public function createAccount(int $tenantId, array $input): array
    {
        $staffId = isset($input['staff_id']) && $input['staff_id'] !== '' ? (int) $input['staff_id'] : 0;

        if ($staffId > 0) {
            return $this->provisionAccess($tenantId, $staffId, $input);
        }

        $v = new Validator($input);
        $name = $v->string('name', required: true, min: 2, max: 120);
        $v->email('email', required: true);
        $v->validate();

        // Crea la ficha del miembro (sin publicar como especialista si no se indica especialidad) y luego aprovisiona en ID
        $newId = $this->staff->create($tenantId, [
            'name'                  => $name,
            'specialty'             => $v->string('specialty', max: 500) ?? 'Personal operativo',
            'commission_rate'       => 0.0,
            'is_active'             => true,
            'use_business_schedule' => true,
        ]);

        try {
            return $this->provisionAccess($tenantId, $newId, $input);
        } catch (\Throwable $e) {
            // Rollback limpio si ID rechaza el correo o falla SMTP: no dejar ficha huérfana
            $this->staff->delete($tenantId, $newId);
            throw $e;
        }
    }

    /**
     * Aprovisiona una cuenta con rol `staff` en ID · Access & Identity para que el miembro acceda al panel operativo.
     * Solo guarda `auth_user_id`, `auth_email` y `auth_permissions` en MiStudio (NUNCA contraseñas).
     *
     * @param array<string, mixed> $input { "email": string, "permissions"?: list<string> }
     * @return array<string, mixed>
     */
    public function provisionAccess(int $tenantId, int $id, array $input): array
    {
        $member = $this->get($tenantId, $id);
        if (!empty($member['auth_user_id'])) {
            throw new ConflictException('Este miembro ya tiene una cuenta de acceso vinculada en ID.', 'ALREADY_PROVISIONED');
        }

        $v = new Validator($input);
        $email = $v->email('email', required: true);
        $rawRec = $input['recovery_email'] ?? $input['recoveryEmail'] ?? null;
        $recoveryEmail = null;
        if (is_string($rawRec) && trim($rawRec) !== '') {
            $trimmedRec = strtolower(trim($rawRec));
            if (filter_var($trimmedRec, FILTER_VALIDATE_EMAIL) === false || strlen($trimmedRec) > 160) {
                $v->addError('recovery_email', 'Ingresa un correo de recuperación válido.');
            } elseif ($email !== null && strtolower($email) === $trimmedRec) {
                $v->addError('recovery_email', 'El correo de recuperación debe ser distinto al correo principal.');
            } else {
                $recoveryEmail = $trimmedRec;
            }
        }
        $v->validate();
        $emailLower = strtolower((string) $email);

        $permissions = array_key_exists('permissions', $input)
            ? StaffRepository::normalizePermissions(is_array($input['permissions']) ? $input['permissions'] : [])
            : StaffRepository::DEFAULT_STAFF_PERMISSIONS;
        if ($permissions === []) {
            throw new ValidationException(['permissions' => 'Selecciona al menos un módulo permitido para esta cuenta Staff.']);
        }

        $existingByEmail = $this->staff->findByAuthEmail($emailLower);
        if ($existingByEmail !== null && (int) $existingByEmail['id'] !== $id) {
            throw new ConflictException('Ese correo ya está asignado a otro miembro del personal.', 'EMAIL_TAKEN');
        }

        $tenant = $this->tenants->findById($tenantId);
        $slug = is_array($tenant) && !empty($tenant['slug']) ? (string) $tenant['slug'] : '';
        $prefix = rtrim($this->appUrl, '/') . $this->basePath;
        $loginUrl = $slug !== ''
            ? \App\Support\StudioUrl::loginUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains)
            : "{$prefix}/login";

        $authUserId = null;
        $tempPassword = null;
        $emailSent = false;
        $mode = 'id';

        if ($this->idAuth->isConfigured()) {
            $provPayload = [
                'email'              => $emailLower,
                'name'               => (string) $member['name'],
                'role'               => 'staff',
                'sendEmail'          => true,
                'loginUrl'           => $loginUrl,
                'passwordChangeMode' => 'recommended',
            ];
            if ($recoveryEmail !== null) {
                $provPayload['recoveryEmail'] = $recoveryEmail;
            }
            $prov = $this->idAuth->provisionUser($provPayload, "staff-provision-{$tenantId}-{$id}");

            if (!$prov['ok']) {
                $errMsg = (string) ($prov['data']['error'] ?? $prov['data']['message'] ?? 'No se pudo crear la cuenta en ID.');
                $errCode = (string) ($prov['data']['code'] ?? 'ID_PROVISION_FAILED');
                throw new AppException($errMsg, $prov['status'] >= 400 ? $prov['status'] : 502, $errCode);
            }

            $authUserId = isset($prov['data']['user']['id']) ? (string) $prov['data']['user']['id'] : null;
            $tempPassword = isset($prov['data']['temporaryPassword']) ? (string) $prov['data']['temporaryPassword'] : null;
            $emailSent = !empty($prov['data']['emailSent']);
        } elseif ($this->isDev) {
            $authUserId = "dev-staff-{$tenantId}-{$id}";
            $mode = 'dev_mock';
        } else {
            throw new AppException('El servicio de autenticación ID no está configurado.', 503, 'AUTH_NOT_CONFIGURED');
        }

        if ($authUserId === null || $authUserId === '') {
            throw new AppException('ID no devolvió un identificador de usuario válido.', 502, 'ID_INVALID_RESPONSE');
        }

        $this->staff->update($tenantId, $id, [
            'auth_user_id'     => $authUserId,
            'auth_email'       => $emailLower,
            'auth_active'      => true,
            'auth_permissions' => $permissions,
        ]);

        return [
            'staff'              => $this->get($tenantId, $id),
            'auth_user_id'       => $authUserId,
            'permissions'        => $permissions,
            'temporary_password' => $tempPassword,
            'email_sent'         => $emailSent,
            'login_url'          => $loginUrl,
            'mode'               => $mode,
        ];
    }

    /**
     * Actualiza los módulos permitidos para una cuenta `staff` existente.
     *
     * @param array<string, mixed> $input { "permissions": list<string> }
     * @return array<string, mixed>
     */
    public function updatePermissions(int $tenantId, int $id, array $input): array
    {
        $member = $this->get($tenantId, $id);
        if (empty($member['auth_user_id'])) {
            throw new ConflictException('Este miembro aún no tiene cuenta de acceso en ID.', 'NO_AUTH_ACCOUNT');
        }

        $raw = is_array($input['permissions'] ?? null) ? $input['permissions'] : [];
        $permissions = StaffRepository::normalizePermissions($raw);
        if ($permissions === []) {
            throw new ValidationException(['permissions' => 'Selecciona al menos un módulo permitido para esta cuenta Staff.']);
        }

        $this->staff->update($tenantId, $id, ['auth_permissions' => $permissions]);

        return $this->get($tenantId, $id);
    }

    /**
     * Activa o suspende la cuenta de personal en ID (`PATCH /api/v1/users/:userId/status`).
     * Al suspender (`is_active: false`), ID revoca todas sus sesiones activas de inmediato.
     *
     * @param array<string, mixed> $input { "is_active": bool }
     * @return array<string, mixed>
     */
    public function updateAccessStatus(int $tenantId, int $id, array $input): array
    {
        $member = $this->get($tenantId, $id);
        if (empty($member['auth_user_id'])) {
            throw new ConflictException('Este miembro aún no tiene cuenta de acceso en ID.', 'NO_AUTH_ACCOUNT');
        }

        if (!array_key_exists('is_active', $input)) {
            throw new AppException('Indica el estado is_active (true/false).', 422, 'VALIDATION_ERROR');
        }

        $isActive = filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN);
        $idSynced = false;

        if ($this->idAuth->isConfigured()) {
            $res = $this->idAuth->setUserStatus((string) $member['auth_user_id'], $isActive);
            if (!$res['ok']) {
                throw new AppException(
                    (string) ($res['data']['error'] ?? 'No se pudo actualizar el estado de la cuenta en ID.'),
                    $res['status'] >= 400 ? $res['status'] : 502,
                    'ID_STATUS_SYNC_FAILED',
                );
            }
            $idSynced = true;
        }

        $this->staff->update($tenantId, $id, ['auth_active' => $isActive]);

        return [
            'staff'     => $this->get($tenantId, $id),
            'is_active' => $isActive,
            'id_synced' => $idSynced,
        ];
    }

    /**
     * Reemplaza la semana laboral personalizada. Días omitidos = no labora.
     *
     * @param array<string, mixed> $input { "schedules": [...], "use_business_schedule"?: bool }
     * @return array<string, mixed>
     */
    public function updateSchedules(int $tenantId, int $id, array $input): array
    {
        $this->get($tenantId, $id);

        $useBusiness = (bool) ($input['use_business_schedule'] ?? false);
        if ($useBusiness) {
            $this->staff->update($tenantId, $id, ['use_business_schedule' => true]);

            return $this->get($tenantId, $id);
        }

        $schedules = ScheduleValidator::validate($input['schedules'] ?? null);

        $this->transaction->run(function () use ($tenantId, $id, $schedules): void {
            $this->staff->update($tenantId, $id, ['use_business_schedule' => false]);
            $this->schedules->replaceForStaff($tenantId, $id, $schedules);
        });

        return $this->get($tenantId, $id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validate(array $input): array
    {
        $v = new Validator($input);
        $rawAvatar = $input['avatar_url'] ?? null;
        $avatarUrl = SocialLink::isLocalUpload($rawAvatar)
            ? $rawAvatar
            : $v->url('avatar_url', max: 500);

        $data = [
            'name'                  => $v->string('name', required: true, max: 120, min: 2),
            'specialty'             => $v->string('specialty', max: 500),
            'avatar_url'            => $avatarUrl,
            'phone'                 => $v->phone('phone', countryCode: $this->policy->countryCode),
            'commission_rate'       => $v->decimal('commission_rate', min: 0, max: 100) ?? 0.0,
            'is_active'             => $v->bool('is_active', default: true),
            'use_business_schedule' => $v->bool('use_business_schedule', default: false),
        ];
        foreach (SocialLink::PROFILES as $field => $profileUrl) {
            $data[$field] = SocialLink::normalize($v, $input, $field, $profileUrl);
        }
        $v->validate();

        return $data;
    }
}
