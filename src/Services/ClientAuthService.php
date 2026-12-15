<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AppointmentRepository;
use App\Repositories\ClientRepository;
use App\Repositories\GlobalUserRepository;
use App\Support\BookingPolicy;
use App\Support\Phone;
use App\Support\Validator;
use DateTimeImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Cuentas globales de clientes MiStudio (1 sola cuenta válida en todos los estudios)
 * + auto-vinculación aislada por negocio en `clients` + "Mis citas" y "Mis estudios".
 */
final class ClientAuthService
{
    private const TTL_SECONDS = 30 * 24 * 3600; // 30 días

    public function __construct(
        private readonly ClientRepository $clients,
        private readonly GlobalUserRepository $globalUsers,
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentService $appointmentService,
        private readonly ExternalAuthClient $authApi,
        private readonly MailerService $mailer,
        private readonly BookingPolicy $policy,
        private readonly string $jwtSecret,
        private readonly string $googleClientId,
        private readonly string $basePath = '',
        private readonly bool $isDev = false,
        private readonly string $appUrl = '',
        private readonly string $baseDomain = '',
        private readonly bool $useSubdomains = false,
        private readonly ?ClientGoogleAuthService $googleAuth = null,
    ) {
    }

    /**
     * Registro global con correo y contraseña.
     * Vincula automáticamente su ficha local en este estudio (conservando historial de invitado por WhatsApp).
     *
     * @param array<string, mixed> $input
     * @return array{client: array<string, mixed>, token: string}
     */
    public function register(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $name = $v->string('name', required: true, max: 120, min: 2);
        $phone = $v->phone('phone', required: true, countryCode: $this->policy->countryCode);
        $email = $v->email('email', required: true);
        $password = $v->string('password', required: true, max: 100, min: 6);
        $v->validate();

        $emailLower = strtolower((string) $email);

        if ($this->globalUsers->findByEmail($emailLower) !== null || $this->clients->findAuthByEmail($tenantId, $emailLower) !== null) {
            throw new ConflictException('Ya existe una cuenta registrada con este correo. Inicia sesión.', 'EMAIL_TAKEN');
        }

        if ($this->globalUsers->findByPhone((string) $phone) !== null) {
            throw new ConflictException('Ya existe una cuenta con ese WhatsApp. Inicia sesión con tu correo o teléfono.', 'PHONE_TAKEN');
        }

        $existingLocalByPhone = $this->clients->findAuthByPhone($tenantId, (string) $phone);
        if ($existingLocalByPhone !== null && (!empty($existingLocalByPhone['password_hash']) || !empty($existingLocalByPhone['google_id']))) {
            throw new ConflictException('Ya existe una cuenta con ese WhatsApp. Inicia sesión con tu correo o teléfono.', 'PHONE_TAKEN');
        }

        $hash = password_hash((string) $password, PASSWORD_DEFAULT);
        $ext = $this->authApi->syncClient('register', [
            'name'     => $name,
            'phone'    => $phone,
            'email'    => $emailLower,
            'password' => $password,
        ]);

        $globalId = $this->globalUsers->create([
            'name'             => $name,
            'phone'            => $phone,
            'email'            => $emailLower,
            'password_hash'    => $hash,
            'external_user_id' => isset($ext['id']) ? (string) $ext['id'] : null,
        ]);

        $globalUser = $this->globalUsers->findById($globalId);
        $local = $this->ensureLocalClient($tenantId, $globalUser);

        return [
            'client' => $this->publicProfile($local),
            'token'  => $this->issueToken($tenantId, (int) $local['id'], $globalId),
        ];
    }

    /**
     * Inicio de sesión global con correo o WhatsApp + contraseña.
     * Funciona en cualquier negocio de MiStudio: si es su primera vez en este local, auto-vincula su ficha local.
     *
     * @param array<string, mixed> $input
     * @return array{client: array<string, mixed>, token: string}
     */
    public function login(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $identifier = $v->string('identifier', required: true, max: 160);
        $password = $v->string('password', required: true, max: 100);
        $v->validate();

        $globalUser = null;
        if (str_contains((string) $identifier, '@')) {
            $globalUser = $this->globalUsers->findByEmail((string) $identifier);
        } else {
            $normalized = Phone::normalize((string) $identifier, $this->policy->countryCode);
            if ($normalized !== null) {
                $globalUser = $this->globalUsers->findByPhone($normalized);
            }
        }

        // Compatibilidad con cuentas locales antiguas aún sin migrar a global_users
        if ($globalUser === null) {
            $legacy = str_contains((string) $identifier, '@')
                ? $this->clients->findAuthByEmail($tenantId, (string) $identifier)
                : (($norm = Phone::normalize((string) $identifier, $this->policy->countryCode)) !== null ? $this->clients->findAuthByPhone($tenantId, $norm) : null);

            if ($legacy !== null && !empty($legacy['password_hash']) && password_verify((string) $password, (string) $legacy['password_hash'])) {
                $globalUser = $this->promoteLegacyClient($tenantId, $legacy);
            }
        }

        if ($globalUser === null || empty($globalUser['password_hash']) || !password_verify((string) $password, (string) $globalUser['password_hash'])) {
            throw new ValidationException(['identifier' => 'Correo/WhatsApp o contraseña incorrectos.']);
        }

        $local = $this->ensureLocalClient($tenantId, $globalUser);

        return [
            'client' => $this->publicProfile($local),
            'token'  => $this->issueToken($tenantId, (int) $local['id'], (int) $globalUser['id']),
        ];
    }

    /**
     * Paso 1 de recuperación: genera un código de 6 dígitos (15 min) y lo envía al correo registrado.
     * Nunca revela si la cuenta existe o no cuando no hay coincidencia.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function requestPasswordReset(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $identifier = $v->string('identifier', required: true, max: 160);
        $v->validate();

        $globalUser = $this->findGlobalUserByIdentifier($tenantId, (string) $identifier, promoteLegacy: true);

        $generic = [
            'ok'      => true,
            'message' => 'Si encontramos una cuenta asociada, te enviamos un código de 6 dígitos a tu correo registrado.',
        ];

        if ($globalUser === null || empty($globalUser['email'])) {
            return $generic;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s');

        $this->globalUsers->setResetCode(
            (int) $globalUser['id'],
            password_hash($code, PASSWORD_DEFAULT),
            $expiresAt,
        );

        $this->mailer->sendClientPasswordReset(
            (string) $globalUser['email'],
            (string) ($globalUser['name'] ?? 'Cliente'),
            $code,
        );

        $res = $generic + ['masked_email' => $this->maskEmail((string) $globalUser['email'])];
        if ($this->isDev) {
            $res['dev_reset_code'] = $code;
        }

        return $res;
    }

    /**
     * Paso 2 de recuperación: valida código de 6 dígitos, actualiza la contraseña global en todos los negocios
     * e inicia sesión automáticamente.
     *
     * @param array<string, mixed> $input
     * @return array{client: array<string, mixed>, token: string}
     */
    public function resetPassword(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $identifier = $v->string('identifier', required: true, max: 160);
        $code = $v->string('code', required: true, min: 4, max: 10);
        $newPassword = $v->string('new_password', required: true, min: 6, max: 100);
        $confirmPassword = $v->string('confirm_password', required: false, max: 100);
        if ($confirmPassword !== null && $newPassword !== null && $confirmPassword !== $newPassword) {
            $v->addError('confirm_password', 'Las contraseñas no coinciden.');
        }
        $v->validate();

        $globalUser = $this->findGlobalUserByIdentifier($tenantId, (string) $identifier, promoteLegacy: false);
        if ($globalUser === null || empty($globalUser['password_reset_code_hash']) || empty($globalUser['password_reset_expires_at'])) {
            throw new ValidationException(['code' => 'Código inválido o expirado. Solicita uno nuevo.']);
        }

        if (new DateTimeImmutable((string) $globalUser['password_reset_expires_at']) < new DateTimeImmutable('now')) {
            $this->globalUsers->setResetCode((int) $globalUser['id'], null, null);
            throw new ValidationException(['code' => 'El código expiró. Solicita uno nuevo.']);
        }

        if (!password_verify(trim((string) $code), (string) $globalUser['password_reset_code_hash'])) {
            throw new ValidationException(['code' => 'Código incorrecto. Verifica e intenta de nuevo.']);
        }

        $newHash = password_hash((string) $newPassword, PASSWORD_DEFAULT);
        $globalId = (int) $globalUser['id'];

        $this->globalUsers->update($globalId, ['password_hash' => $newHash]);
        $this->globalUsers->setResetCode($globalId, null, null);
        $this->clients->syncGlobalNameAndPassword($globalId, ['password_hash' => $newHash]);

        $freshGlobal = $this->globalUsers->findById($globalId) ?? $globalUser;
        $local = $this->ensureLocalClient($tenantId, $freshGlobal);

        return [
            'client' => $this->publicProfile($local),
            'token'  => $this->issueToken($tenantId, (int) $local['id'], $globalId),
        ];
    }

    /** @return array<string, mixed>|null */
    private function findGlobalUserByIdentifier(int $tenantId, string $identifier, bool $promoteLegacy): ?array
    {
        $globalUser = null;
        if (str_contains($identifier, '@')) {
            $globalUser = $this->globalUsers->findByEmail($identifier);
        } else {
            $normalized = Phone::normalize($identifier, $this->policy->countryCode);
            if ($normalized !== null) {
                $globalUser = $this->globalUsers->findByPhone($normalized);
            }
        }

        if ($globalUser === null && $promoteLegacy) {
            $legacy = str_contains($identifier, '@')
                ? $this->clients->findAuthByEmail($tenantId, $identifier)
                : (($norm = Phone::normalize($identifier, $this->policy->countryCode)) !== null ? $this->clients->findAuthByPhone($tenantId, $norm) : null);

            if ($legacy !== null && (!empty($legacy['password_hash']) || !empty($legacy['email']))) {
                $globalUser = $this->promoteLegacyClient($tenantId, $legacy);
            }
        }

        return $globalUser;
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return $email;
        }
        [$local, $domain] = $parts;
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible . '***@' . $domain;
    }

    /**
     * Inicio de sesión / registro global con Google Identity (ID Token).
     *
     * @param array<string, mixed> $input { credential: string, phone?: string }
     * @return array{client?: array<string, mixed>, token?: string, needs_phone?: bool, email?: string, name?: string}
     */
    public function loginWithGoogle(int $tenantId, array $input): array
    {
        if ($this->googleClientId === '') {
            throw new AppException('El inicio de sesión con Google aún no está configurado en el servidor.', 501, 'GOOGLE_NOT_CONFIGURED');
        }

        $v = new Validator($input);
        $credential = $v->string('credential', required: true, max: 4096);
        $phone = $v->phone('phone', required: false, countryCode: $this->policy->countryCode);
        $v->validate();

        $info = $this->verifyGoogleIdToken((string) $credential);
        $googleId = (string) $info['sub'];
        $email = strtolower(trim((string) $info['email']));
        $name = trim((string) ($info['name'] ?? explode('@', $email)[0]));
        $picture = trim((string) ($info['picture'] ?? ''));
        if ($picture !== '' && !str_starts_with($picture, 'https://')) {
            $picture = '';
        }

        $globalUser = $this->globalUsers->findByGoogle($googleId)
            ?? $this->globalUsers->findByEmail($email);

        if ($globalUser !== null) {
            $gPatch = [];
            if (empty($globalUser['google_id'])) {
                $gPatch['google_id'] = $googleId;
            }
            if (empty($globalUser['avatar_url']) && $picture !== '') {
                $gPatch['avatar_url'] = $picture;
            }
            if ($gPatch !== []) {
                $this->globalUsers->update((int) $globalUser['id'], $gPatch);
                $globalUser = $this->globalUsers->findById((int) $globalUser['id']);
                if (isset($gPatch['avatar_url'])) {
                    $this->clients->syncGlobalAvatar((int) $globalUser['id'], $gPatch['avatar_url']);
                }
            }
            $local = $this->ensureLocalClient($tenantId, $globalUser);

            return [
                'client' => $this->publicProfile($local),
                'token'  => $this->issueToken($tenantId, (int) $local['id'], (int) $globalUser['id']),
            ];
        }

        if ($phone === null) {
            return ['needs_phone' => true, 'email' => $email, 'name' => $name];
        }

        $existingGlobalByPhone = $this->globalUsers->findByPhone($phone);
        if ($existingGlobalByPhone !== null) {
            $gid = (int) $existingGlobalByPhone['id'];
            $patch = [
                'name'      => $name ?: $existingGlobalByPhone['name'],
                'email'     => $existingGlobalByPhone['email'] ?: $email,
                'google_id' => $googleId,
            ];
            if (empty($existingGlobalByPhone['avatar_url']) && $picture !== '') {
                $patch['avatar_url'] = $picture;
            }
            $this->globalUsers->update($gid, $patch);
        } else {
            $gid = $this->globalUsers->create([
                'name'       => $name,
                'phone'      => $phone,
                'email'      => $email,
                'avatar_url' => $picture !== '' ? $picture : null,
                'google_id'  => $googleId,
            ]);
        }

        $globalUser = $this->globalUsers->findById($gid);
        $local = $this->ensureLocalClient($tenantId, $globalUser);

        return [
            'client' => $this->publicProfile($local),
            'token'  => $this->issueToken($tenantId, (int) $local['id'], $gid),
        ];
    }

    /**
     * Resuelve la sesión del cliente desde el JWT global.
     * Si el cliente visita un negocio nuevo de MiStudio con su cookie global,
     * auto-vincula silenciosamente su ficha local en ese tenant sin pedirle registro.
     *
     * @return array<string, mixed>|null
     */
    public function fromToken(int $tenantId, ?string $token): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }

        // Acepta sesiones emitidas por el canal aislado `mistudio_client_session` (CLIENT_JWT_SECRET)
        if ($this->googleAuth !== null) {
            $googleSessionClient = $this->googleAuth->resolveClientFromToken($tenantId, $token);
            if ($googleSessionClient !== null) {
                return $googleSessionClient;
            }
        }

        try {
            $payload = (array) JWT::decode($token, new Key($this->secret(), 'HS256'));
        } catch (\Throwable) {
            return null;
        }

        if (($payload['typ'] ?? null) !== 'client') {
            return null;
        }

        $globalId = (int) ($payload['gid'] ?? 0);
        if ($globalId > 0) {
            $globalUser = $this->globalUsers->findById($globalId);
            if ($globalUser === null) {
                return null;
            }
            $local = $this->ensureLocalClient($tenantId, $globalUser);

            return $this->publicProfile($local);
        }

        // Respaldo para tokens legados sin gid
        if ((int) ($payload['tid'] ?? 0) !== $tenantId) {
            return null;
        }
        $row = $this->clients->findAuthById($tenantId, (int) ($payload['sub'] ?? 0));

        return $row === null ? null : $this->publicProfile($row);
    }

    /**
     * Lista de estudios que este cliente ya ha visitado / vinculado ("Mis estudios") para cambiar de portal en 1 toque.
     *
     * @return list<array<string, mixed>>
     */
    public function studios(int $tenantId, int $clientId): array
    {
        $row = $this->clients->findAuthById($tenantId, $clientId);
        $globalId = (int) ($row['global_user_id'] ?? 0);
        if ($globalId <= 0) {
            return [];
        }

        $base = rtrim($this->basePath, '/');

        return array_map(fn (array $s): array => [
            'tenant_id'          => $s['tenant_id'],
            'slug'               => $s['slug'],
            'name'               => $s['name'],
            'logo_url'           => $s['logo_url'],
            'tagline'            => $s['tagline'],
            'appointments_count' => $s['appointments_count'],
            'url'                => \App\Support\StudioUrl::publicUrl((string) $s['slug'], $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains, relativeWhenPathMode: true),
            'is_current'         => $s['tenant_id'] === $tenantId,
        ], $this->globalUsers->listStudios($globalId));
    }

    /** @return list<int> IDs de servicios previos del cliente elegibles para retoque. */
    public function retouchServiceIds(int $tenantId, int $clientId): array
    {
        return $this->appointments->bookedServiceIdsForClient($tenantId, $clientId);
    }

    /** @return list<array<string, mixed>> */
    public function appointments(int $tenantId, int $clientId): array
    {
        $this->appointments->syncTimeStatuses($tenantId);
        $now = new DateTimeImmutable('now');

        return array_map(static function (array $a) use ($now): array {
            $apptAt = new DateTimeImmutable("{$a['appointment_date']} {$a['start_time']}:00");
            $isUpcomingActive = in_array($a['status'], ['pending', 'confirmed'], true) && $apptAt > $now;
            $isRetouch = (bool) ($a['is_retouch'] ?? false);
            $paymentStatus = (string) ($a['payment_status'] ?? 'unpaid');
            $paymentDueAt = $a['payment_due_at'] ?? null;
            $paymentDueLabel = null;
            if (is_string($paymentDueAt) && $paymentDueAt !== '') {
                try {
                    $paymentDueLabel = (new DateTimeImmutable($paymentDueAt))->format('d/m/Y');
                } catch (\Throwable) {
                    $paymentDueLabel = null;
                }
            }
            $canPay = $isUpcomingActive
                && in_array($paymentStatus, ['unpaid', 'pending'], true)
                && (($isRetouch && (float) ($a['total_price'] ?? 0) > 0) || (float) ($a['deposit_amount'] ?? 0) > 0);

            return [
                'id'                => $a['id'],
                'code'              => sprintf('C-%06d', $a['id']),
                'date'              => $a['appointment_date'],
                'start_time'        => $a['start_time'],
                'end_time'          => $a['end_time'],
                'service_id'        => (int) $a['service_id'],
                'staff_id'          => (int) $a['staff_id'],
                'is_retouch'        => $isRetouch,
                'total_price'          => $a['total_price'],
                'deposit_amount'       => (float) ($a['deposit_amount'] ?? 0),
                'payment_status'       => $paymentStatus,
                'payment_method'       => $a['payment_method'] ?? null,
                'client_membership_id' => $a['client_membership_id'] ?? null,
                'payment_due_at'       => $paymentDueAt,
                'payment_due_label' => $paymentDueLabel,
                'status'            => $a['status'],
                'status_label'      => AppointmentService::STATUS_LABELS[$a['status']] ?? $a['status'],
                'client_notes'      => $a['client_notes'],
                'service_name'      => $a['service_name'],
                'staff_name'        => $a['staff_name'],
                'can_cancel'        => $isUpcomingActive,
                'can_reschedule'    => $isUpcomingActive,
                'can_pay'           => $canPay,
            ];
        }, $this->appointments->forClient($tenantId, $clientId, 50));
    }

    /**
     * Reagenda una cita activa del cliente conservando su pago.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function rescheduleAppointment(int $tenantId, int $clientId, int $appointmentId, array $input): array
    {
        $this->appointmentService->rescheduleByClient($tenantId, $clientId, $appointmentId, $input);

        $updated = $this->appointments($tenantId, $clientId);
        foreach ($updated as $item) {
            if ((int) $item['id'] === $appointmentId) {
                return $item;
            }
        }

        return ['id' => $appointmentId, 'rescheduled' => true];
    }

    /** @return array<string, mixed> */
    public function cancelAppointment(int $tenantId, int $clientId, int $appointmentId): array
    {
        $this->appointments->syncTimeStatuses($tenantId);
        $appt = $this->appointments->find($tenantId, $appointmentId);
        if ($appt === null || (int) $appt['client_id'] !== $clientId) {
            throw new NotFoundException('La cita no existe.');
        }

        if (!in_array($appt['status'], ['pending', 'confirmed'], true)) {
            throw new ConflictException('Esta cita ya está en proceso o finalizada y no puede cancelarse.', 'INVALID_TRANSITION');
        }

        $apptAt = new DateTimeImmutable("{$appt['appointment_date']} {$appt['start_time']}:00");
        if ($apptAt <= new DateTimeImmutable('now')) {
            throw new ConflictException('No se puede cancelar una cita que ya inició o pasó.', 'PAST_APPOINTMENT');
        }

        $this->appointmentService->changeStatus($tenantId, $appointmentId, ['status' => 'cancelled']);

        $updated = $this->appointments($tenantId, $clientId);
        foreach ($updated as $item) {
            if ((int) $item['id'] === $appointmentId) {
                return $item;
            }
        }

        return ['id' => $appointmentId, 'status' => 'cancelled', 'status_label' => 'Cancelada'];
    }

    /**
     * Actualiza el perfil global del cliente y sincroniza sus fichas locales vinculadas.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateProfile(int $tenantId, int $clientId, array $input): array
    {
        $current = $this->clients->findAuthById($tenantId, $clientId);
        if ($current === null) {
            throw new NotFoundException('Tu cuenta no fue encontrada.');
        }
        $globalId = (int) ($current['global_user_id'] ?? 0);

        $v = new Validator($input);
        $name = $v->string('name', required: true, min: 2, max: 120);
        $phone = $v->phone('phone', required: true, countryCode: $this->policy->countryCode);
        $email = $v->email('email', required: false);
        $currentPassword = $v->string('current_password', required: false, max: 100);
        $newPassword = $v->string('new_password', required: false, min: 6, max: 100);
        $v->validate();

        $byPhone = $this->clients->findAuthByPhone($tenantId, (string) $phone);
        if ($byPhone !== null && (int) $byPhone['id'] !== $clientId) {
            throw new ConflictException('Ya existe otra cuenta registrada con ese WhatsApp.', 'PHONE_TAKEN');
        }
        if ($globalId > 0) {
            $gPhone = $this->globalUsers->findByPhone((string) $phone);
            if ($gPhone !== null && (int) $gPhone['id'] !== $globalId) {
                throw new ConflictException('Ya existe otra cuenta registrada con ese WhatsApp.', 'PHONE_TAKEN');
            }
        }

        $emailClean = ($email !== null && $email !== '') ? strtolower($email) : null;
        if ($emailClean !== null) {
            $byEmail = $this->clients->findAuthByEmail($tenantId, $emailClean);
            if ($byEmail !== null && (int) $byEmail['id'] !== $clientId) {
                throw new ConflictException('Ya existe otra cuenta registrada con ese correo.', 'EMAIL_TAKEN');
            }
            if ($globalId > 0) {
                $gEmail = $this->globalUsers->findByEmail($emailClean);
                if ($gEmail !== null && (int) $gEmail['id'] !== $globalId) {
                    throw new ConflictException('Ya existe otra cuenta registrada con ese correo.', 'EMAIL_TAKEN');
                }
            }
        }

        $updates = [
            'name'  => $name,
            'phone' => $phone,
            'email' => $emailClean,
        ];

        if ($newPassword !== null && $newPassword !== '') {
            if (!empty($current['password_hash'])) {
                if ($currentPassword === null || !password_verify($currentPassword, (string) $current['password_hash'])) {
                    throw new ValidationException(['current_password' => 'La contraseña actual no coincide.']);
                }
            }
            $updates['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        $this->clients->linkAccount($tenantId, $clientId, $updates);
        if ($globalId > 0) {
            $this->globalUsers->update($globalId, $updates);
            $this->clients->syncGlobalNameAndPassword($globalId, $updates);
        }

        return $this->publicProfile($this->clients->findAuthById($tenantId, $clientId));
    }

    /**
     * Sube y redimensiona (máx. 400x400 px) la foto de perfil del cliente, sincronizándola en su cuenta global.
     *
     * @return array<string, mixed>
     */
    public function uploadAvatar(int $tenantId, int $clientId, ?UploadedFileInterface $file): array
    {
        $current = $this->clients->findAuthById($tenantId, $clientId);
        if ($current === null) {
            throw new NotFoundException('Tu cuenta no fue encontrada.');
        }

        if ($file === null || $file->getError() !== UPLOAD_ERR_OK) {
            throw new ValidationException(['file' => 'Selecciona una imagen válida (JPG, PNG o WebP).']);
        }
        if (($file->getSize() ?? 0) > 5 * 1024 * 1024) {
            throw new ValidationException(['file' => 'La imagen no debe superar los 5 MB.']);
        }

        $stream = $file->getStream();
        $stream->rewind();
        $bytes = $stream->getContents();
        if ($bytes === '') {
            throw new ValidationException(['file' => 'El archivo de imagen está vacío.']);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->buffer($bytes);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($allowed[$mime])) {
            throw new ValidationException(['file' => 'Solo se permiten imágenes JPG, PNG o WebP.']);
        }

        $publicRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
        $dir = $publicRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'clients';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new AppException('No se pudo preparar la carpeta de fotos de perfil.', 500, 'UPLOAD_DIR_ERROR');
        }

        $ext = $allowed[$mime];
        $outBytes = $bytes;

        // Redimensiona y comprime a cuadrado centrado de máx. 400x400 px si GD está disponible
        if (function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
            $src = @imagecreatefromstring($bytes);
            if ($src !== false) {
                $sw = imagesx($src);
                $sh = imagesy($src);
                $side = min($sw, $sh);
                $sx = (int) floor(($sw - $side) / 2);
                $sy = (int) floor(($sh - $side) / 2);
                $targetSize = min(400, max(1, $side));

                $dst = imagecreatetruecolor($targetSize, $targetSize);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefill($dst, 0, 0, $transparent);
                imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $targetSize, $targetSize, $side, $side);

                ob_start();
                if (function_exists('imagewebp')) {
                    imagewebp($dst, null, 82);
                    $ext = 'webp';
                } else {
                    imagejpeg($dst, null, 84);
                    $ext = 'jpg';
                }
                $rendered = ob_get_clean();
                imagedestroy($src);
                imagedestroy($dst);
                if (is_string($rendered) && $rendered !== '') {
                    $outBytes = $rendered;
                }
            }
        }

        $filename = sprintf('c%d_%s.%s', $clientId, bin2hex(random_bytes(8)), $ext);
        $destPath = $dir . DIRECTORY_SEPARATOR . $filename;
        if (@file_put_contents($destPath, $outBytes) === false) {
            throw new AppException('No se pudo guardar la foto de perfil.', 500, 'UPLOAD_WRITE_ERROR');
        }

        $this->deleteLocalAvatarFile($current['avatar_url'] ?? null);

        $prefix = $this->basePath !== '' ? rtrim($this->basePath, '/') : '';
        $publicUrl = "{$prefix}/uploads/clients/{$filename}";

        $this->clients->updateAvatar($tenantId, $clientId, $publicUrl);
        $gid = (int) ($current['global_user_id'] ?? 0);
        if ($gid > 0) {
            $this->globalUsers->update($gid, ['avatar_url' => $publicUrl]);
            $this->clients->syncGlobalAvatar($gid, $publicUrl);
        }

        return $this->publicProfile($this->clients->findAuthById($tenantId, $clientId));
    }

    /** Elimina la foto de perfil del cliente para volver a mostrar sus iniciales. @return array<string, mixed> */
    public function deleteAvatar(int $tenantId, int $clientId): array
    {
        $current = $this->clients->findAuthById($tenantId, $clientId);
        if ($current === null) {
            throw new NotFoundException('Tu cuenta no fue encontrada.');
        }

        $this->deleteLocalAvatarFile($current['avatar_url'] ?? null);
        $this->clients->updateAvatar($tenantId, $clientId, null);

        $gid = (int) ($current['global_user_id'] ?? 0);
        if ($gid > 0) {
            $this->globalUsers->update($gid, ['avatar_url' => null]);
            $this->clients->syncGlobalAvatar($gid, null);
        }

        return $this->publicProfile($this->clients->findAuthById($tenantId, $clientId));
    }

    private function deleteLocalAvatarFile(?string $url): void
    {
        if ($url === null || trim($url) === '' || str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return;
        }
        $clean = ltrim(explode('?', $url, 2)[0], '/');
        $prefix = ltrim(rtrim($this->basePath, '/'), '/');
        if ($prefix !== '' && str_starts_with($clean, $prefix . '/')) {
            $clean = substr($clean, strlen($prefix) + 1);
        }
        if (!str_starts_with($clean, 'uploads/clients/')) {
            return;
        }
        $publicRoot = realpath(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public');
        if ($publicRoot === false) {
            return;
        }
        $full = realpath($publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean));
        if ($full !== false && str_starts_with($full, $publicRoot) && is_file($full)) {
            @unlink($full);
        }
    }

    /**
     * Garantiza que exista una ficha local en `clients` para ($tenantId, $globalUser),
     * heredando automáticamente citas previas de invitado si coincide el WhatsApp.
     *
     * @param array<string, mixed> $globalUser
     * @return array<string, mixed>
     */
    private function ensureLocalClient(int $tenantId, array $globalUser): array
    {
        $gid = (int) $globalUser['id'];
        $local = $this->clients->findAuthByGlobalUser($tenantId, $gid);
        if ($local !== null) {
            if (empty($local['avatar_url']) && !empty($globalUser['avatar_url'])) {
                $this->clients->updateAvatar($tenantId, (int) $local['id'], (string) $globalUser['avatar_url']);
                $local['avatar_url'] = $globalUser['avatar_url'];
            }

            return $local;
        }

        if (!empty($globalUser['phone'])) {
            $byPhone = $this->clients->findAuthByPhone($tenantId, (string) $globalUser['phone']);
            if ($byPhone !== null && (empty($byPhone['global_user_id']) || (int) $byPhone['global_user_id'] === $gid)) {
                $cid = (int) $byPhone['id'];
                $this->clients->linkAccount($tenantId, $cid, [
                    'global_user_id' => $gid,
                    'name'           => $globalUser['name'],
                    'email'          => $globalUser['email'],
                    'avatar_url'     => $globalUser['avatar_url'] ?? ($byPhone['avatar_url'] ?? null),
                    'password_hash'  => $globalUser['password_hash'],
                    'google_id'      => $globalUser['google_id'],
                    'google_sub'     => $globalUser['google_sub'] ?? $globalUser['google_id'],
                ]);

                return $this->clients->findAuthById($tenantId, $cid) ?? $byPhone;
            }
        }

        if (!empty($globalUser['email'])) {
            $byEmail = $this->clients->findAuthByEmail($tenantId, (string) $globalUser['email']);
            if ($byEmail !== null && (empty($byEmail['global_user_id']) || (int) $byEmail['global_user_id'] === $gid)) {
                $cid = (int) $byEmail['id'];
                $this->clients->linkAccount($tenantId, $cid, [
                    'global_user_id' => $gid,
                    'name'           => $globalUser['name'],
                    'phone'          => $globalUser['phone'],
                    'avatar_url'     => $globalUser['avatar_url'] ?? ($byEmail['avatar_url'] ?? null),
                    'password_hash'  => $globalUser['password_hash'],
                    'google_id'      => $globalUser['google_id'],
                ]);

                return $this->clients->findAuthById($tenantId, $cid) ?? $byEmail;
            }
        }

        $cid = $this->clients->createAccount($tenantId, [
            'global_user_id' => $gid,
            'name'           => $globalUser['name'],
            'phone'          => $globalUser['phone'],
            'email'          => $globalUser['email'],
            'avatar_url'     => $globalUser['avatar_url'] ?? null,
            'password_hash'  => $globalUser['password_hash'],
            'google_id'      => $globalUser['google_id'],
        ]);

        return $this->clients->findAuthById($tenantId, $cid) ?? [
            'id'             => $cid,
            'global_user_id' => $gid,
            'name'           => $globalUser['name'],
            'phone'          => $globalUser['phone'],
            'email'          => $globalUser['email'],
            'password_hash'  => $globalUser['password_hash'],
        ];
    }

    /** @param array<string, mixed> $legacy
     *  @return array<string, mixed> */
    private function promoteLegacyClient(int $tenantId, array $legacy): array
    {
        $existing = (!empty($legacy['email']) ? $this->globalUsers->findByEmail((string) $legacy['email']) : null)
            ?? $this->globalUsers->findByPhone((string) $legacy['phone']);

        if ($existing !== null) {
            $gid = (int) $existing['id'];
        } else {
            $gid = $this->globalUsers->create([
                'name'          => $legacy['name'],
                'phone'         => $legacy['phone'],
                'email'         => $legacy['email'],
                'password_hash' => $legacy['password_hash'],
                'google_id'     => $legacy['google_id'],
            ]);
        }

        $this->clients->linkAccount($tenantId, (int) $legacy['id'], ['global_user_id' => $gid]);

        return $this->globalUsers->findById($gid) ?? $legacy;
    }

    /** @param array<string, mixed>|null $row
     *  @return array<string, mixed> */
    private function publicProfile(?array $row): array
    {
        return [
            'id'             => (int) ($row['id'] ?? 0),
            'global_user_id' => isset($row['global_user_id']) ? (int) $row['global_user_id'] : null,
            'name'           => (string) ($row['name'] ?? ''),
            'phone'          => (string) ($row['phone'] ?? ''),
            'email'          => $row['email'] ?? null,
            'avatar_url'     => $row['avatar_url'] ?? null,
            'has_password'   => !empty($row['password_hash']),
        ];
    }

    private function issueToken(int $tenantId, int $clientId, int $globalUserId): string
    {
        $now = time();

        return JWT::encode([
            'sub' => $clientId,
            'gid' => $globalUserId,
            'tid' => $tenantId,
            'typ' => 'client',
            'iat' => $now,
            'exp' => $now + self::TTL_SECONDS,
        ], $this->secret(), 'HS256');
    }

    private function secret(): string
    {
        $base = $this->jwtSecret !== '' ? $this->jwtSecret : 'citas-client-dev-secret-key';

        return hash('sha256', 'citas-client-jwt:' . $base);
    }

    /** @return array<string, mixed> */
    private function verifyGoogleIdToken(string $credential): array
    {
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
        $raw = @file_get_contents('https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($credential), false, $ctx);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($data) || ($data['aud'] ?? '') !== $this->googleClientId || ($data['email_verified'] ?? '') !== 'true' || empty($data['sub']) || empty($data['email'])) {
            throw new ValidationException(['credential' => 'No se pudo verificar tu cuenta de Google. Intenta de nuevo.']);
        }

        return $data;
    }
}
