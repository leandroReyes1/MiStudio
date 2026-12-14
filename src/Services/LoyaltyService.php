<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AppointmentRepository;
use App\Repositories\LoyaltyRepository;
use App\Repositories\ServiceRepository;
use App\Support\Validator;
use DateTimeImmutable;
use Psr\Http\Message\UploadedFileInterface;

/** Gestión de Tarjetas de Lealtad, sellos automáticos/manuales y escáner QR sin caducidad. */
final class LoyaltyService
{
    public const PRESET_ICONS = ['star', 'heart', 'crown', 'sparkles', 'scissors', 'diamond', 'flower'];

    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly LoyaltyRepository $loyalty,
        private readonly ServiceRepository $services,
        private readonly AppointmentRepository $appointments,
        private readonly string $publicPath = '',
        private readonly string $basePath = '',
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function listCards(int $tenantId): array
    {
        return $this->loyalty->allCards($tenantId);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function createCard(int $tenantId, array $input): array
    {
        $data = $this->validateCard($tenantId, $input);
        $id = $this->loyalty->createCard($tenantId, $data);

        return $this->loyalty->findCard($tenantId, $id) ?? throw new NotFoundException('Tarjeta no encontrada.');
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function updateCard(int $tenantId, int $id, array $input): array
    {
        $current = $this->loyalty->findCard($tenantId, $id)
            ?? throw new NotFoundException('La tarjeta de lealtad no existe.');
        $data = $this->validateCard($tenantId, array_merge($current, $input));
        $this->loyalty->updateCard($tenantId, $id, $data);

        return $this->loyalty->findCard($tenantId, $id) ?? $current;
    }

    /** @return array{deleted: bool} */
    public function deleteCard(int $tenantId, int $id): array
    {
        $this->loyalty->findCard($tenantId, $id) ?? throw new NotFoundException('La tarjeta de lealtad no existe.');

        return ['deleted' => $this->loyalty->deleteCard($tenantId, $id)];
    }

    /** Sube un ícono/logo personalizado para el sello de una tarjeta de lealtad. @return array{url: string} */
    public function uploadStampIcon(int $tenantId, ?UploadedFileInterface $file): array
    {
        if ($file === null || $file->getError() !== UPLOAD_ERR_OK) {
            throw new ValidationException(['file' => 'Selecciona una imagen válida para el sello.']);
        }
        if ($file->getSize() > 2 * 1024 * 1024) {
            throw new ValidationException(['file' => 'La imagen del sello no debe superar 2 MB.']);
        }

        $tmpPath = $file->getStream()->getMetadata('uri');
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = is_string($tmpPath) && is_file($tmpPath) ? (string) $finfo->file($tmpPath) : '';
        if (!isset(self::ALLOWED_MIMES[$mime])) {
            throw new ValidationException(['file' => 'Solo se permiten imágenes PNG, JPG o WEBP.']);
        }

        $ext = self::ALLOWED_MIMES[$mime];
        $relDir = "/uploads/tenant_{$tenantId}/loyalty";
        $absDir = rtrim($this->publicPath, '/\\') . $relDir;
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0775, true);
        }

        $filename = 'stamp_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $file->moveTo($absDir . DIRECTORY_SEPARATOR . $filename);

        return ['url' => rtrim($this->basePath, '/') . $relDir . '/' . $filename];
    }

    /**
     * Tarjetas activas para el Portal Cliente. Si hay cliente autenticado, sincroniza
     * sellos automáticos pendientes y entrega QR permanente + progreso + historial.
     *
     * @return list<array<string, mixed>>
     */
    public function listForClient(int $tenantId, ?int $clientId): array
    {
        $cards = $this->loyalty->allCards($tenantId, onlyActive: true);
        if ($clientId === null) {
            return array_map(static fn (array $c): array => $c + [
                'progress' => null,
            ], $cards);
        }

        $this->syncAutoStampsForClient($tenantId, $clientId);

        $out = [];
        foreach ($cards as $card) {
            $progress = $this->loyalty->getOrCreateProgress($tenantId, (int) $card['id'], $clientId);
            $cycle = (int) $progress['redemptions_count'] + 1;
            $history = $this->loyalty->stampHistoryForCycle($tenantId, (int) $progress['id'], $cycle);
            $maxRed = $card['max_redemptions'];
            $limitReached = $maxRed !== null && (int) $progress['redemptions_count'] >= $maxRed && !$progress['ready_to_redeem'];

            $out[] = $card + [
                'progress' => [
                    'qr_token'          => $progress['qr_token'],
                    'current_stamps'    => (int) $progress['current_stamps'],
                    'stamps_required'   => (int) $card['stamps_required'],
                    'redemptions_count' => (int) $progress['redemptions_count'],
                    'max_redemptions'   => $maxRed,
                    'ready_to_redeem'   => (bool) $progress['ready_to_redeem'],
                    'limit_reached'     => $limitReached,
                    'completed_at'      => $progress['completed_at'],
                    'last_stamped_at'   => $progress['last_stamped_at'],
                    'history'           => $history,
                ],
            ];
        }

        return $out;
    }

    /** Sincroniza sellos automáticos de todas las citas completadas del cliente. */
    public function syncAutoStampsForClient(int $tenantId, int $clientId): void
    {
        $this->appointments->syncTimeStatuses($tenantId);
        foreach ($this->loyalty->completedAppointmentsForClient($tenantId, $clientId) as $appt) {
            $this->awardAutoStampForAppointment($tenantId, $appt);
        }
    }

    /** Suma sello automático a tarjetas en modo 'auto' para una cita completada. @param array<string, mixed> $appointment */
    public function awardAutoStampForAppointment(int $tenantId, array $appointment): void
    {
        $clientId = (int) ($appointment['client_id'] ?? 0);
        $serviceId = (int) ($appointment['service_id'] ?? 0);
        $apptId = (int) ($appointment['id'] ?? 0);
        if ($clientId <= 0 || $serviceId <= 0 || $apptId <= 0) {
            return;
        }

        $cards = $this->loyalty->activeAutoCardsForService($tenantId, $serviceId);
        foreach ($cards as $card) {
            $cardId = (int) $card['id'];
            if ($this->loyalty->hasAutoEventForAppointment($tenantId, $cardId, $apptId)) {
                continue;
            }
            $progress = $this->loyalty->getOrCreateProgress($tenantId, $cardId, $clientId);
            if ($progress['ready_to_redeem']) {
                continue; // Esperando canje antes de iniciar siguiente ciclo
            }
            if ($card['max_redemptions'] !== null && (int) $progress['redemptions_count'] >= (int) $card['max_redemptions']) {
                continue;
            }

            $now = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
            $nextStamps = min((int) $card['stamps_required'], (int) $progress['current_stamps'] + 1);
            $ready = $nextStamps >= (int) $card['stamps_required'];
            $cycle = (int) $progress['redemptions_count'] + 1;

            $this->loyalty->recordEvent(
                $tenantId,
                (int) $progress['id'],
                $cardId,
                $clientId,
                'stamp',
                'auto',
                $cycle,
                $apptId,
                sprintf('Cita completada (%s %s)', (string) ($appointment['appointment_date'] ?? ''), (string) ($appointment['start_time'] ?? '')),
            );
            $this->loyalty->updateProgress(
                $tenantId,
                (int) $progress['id'],
                $nextStamps,
                (int) $progress['redemptions_count'],
                $ready,
                $ready ? $now : $progress['completed_at'],
                $now,
            );
        }
    }

    /** Admin/Staff: consulta estado de un QR escaneado (sin modificar todavía). @return array<string, mixed> */
    public function inspectQr(int $tenantId, string $qrToken): array
    {
        $progress = $this->loyalty->findProgressByQr($tenantId, $qrToken);
        if ($progress === null) {
            throw new NotFoundException('Código QR no reconocido en este negocio.');
        }

        $card = $this->loyalty->findCard($tenantId, (int) $progress['loyalty_card_id']);
        if ($card === null) {
            throw new NotFoundException('La tarjeta asociada ya no existe.');
        }

        // Si es automática, sincroniza citas recién completadas del cliente antes de mostrar
        if ($card['validation_mode'] === 'auto') {
            $this->syncAutoStampsForClient($tenantId, (int) $progress['client_id']);
            $progress = $this->loyalty->findProgressByQr($tenantId, $qrToken) ?? $progress;
        }

        $cycle = (int) $progress['redemptions_count'] + 1;
        $history = $this->loyalty->stampHistoryForCycle($tenantId, (int) $progress['id'], $cycle);
        $maxRed = $card['max_redemptions'];
        $limitReached = $maxRed !== null && (int) $progress['redemptions_count'] >= $maxRed && !$progress['ready_to_redeem'];

        return [
            'qr_token'          => $progress['qr_token'],
            'client'            => [
                'id'    => (int) $progress['client_id'],
                'name'  => $progress['client_name'],
                'phone' => $progress['client_phone'],
            ],
            'card'              => $card,
            'current_stamps'    => (int) $progress['current_stamps'],
            'stamps_required'   => (int) $card['stamps_required'],
            'redemptions_count' => (int) $progress['redemptions_count'],
            'max_redemptions'   => $maxRed,
            'ready_to_redeem'   => (bool) $progress['ready_to_redeem'],
            'limit_reached'     => $limitReached,
            'can_stamp'         => !$progress['ready_to_redeem'] && !$limitReached && $card['is_active'],
            'can_redeem'        => (bool) $progress['ready_to_redeem'],
            'completed_at'      => $progress['completed_at'],
            'history'           => $history,
        ];
    }

    /** Admin/Staff: valida un sello manual tras escanear el QR (con protección anti-duplicado de 120s). @return array<string, mixed> */
    public function stampByQr(int $tenantId, string $qrToken, ?string $notes = null, ?string $validatedBy = null): array
    {
        $info = $this->inspectQr($tenantId, $qrToken);
        if ($info['limit_reached']) {
            throw new ConflictException('Este cliente ya alcanzó el límite máximo de canjes para esta tarjeta.', 'LIMIT_REACHED');
        }
        if ($info['ready_to_redeem']) {
            throw new ConflictException('Esta tarjeta ya está completa y lista para canjear.', 'READY_TO_REDEEM');
        }
        if (!$info['card']['is_active']) {
            throw new ConflictException('Esta tarjeta de lealtad está desactivada.', 'CARD_INACTIVE');
        }

        $progress = $this->loyalty->findProgressByQr($tenantId, $qrToken);
        $secs = $this->loyalty->secondsSinceLastStamp($tenantId, (int) $progress['id']);
        if ($secs !== null && $secs < 120) {
            throw new ConflictException(
                'Este sello ya fue validado hace unos momentos. Espera al menos 2 minutos antes de registrar otro sello en la misma tarjeta.',
                'DUPLICATE_STAMP',
            );
        }

        $card = $info['card'];
        $now = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $nextStamps = min((int) $card['stamps_required'], (int) $progress['current_stamps'] + 1);
        $ready = $nextStamps >= (int) $card['stamps_required'];
        $cycle = (int) $progress['redemptions_count'] + 1;

        $baseNote = ($notes !== null && trim($notes) !== '') ? trim($notes) : 'Sello validado en sucursal';
        $actor = ($validatedBy !== null && trim($validatedBy) !== '') ? trim($validatedBy) : 'Administrador';
        $fullNote = mb_substr("{$baseNote} · por {$actor}", 0, 240);

        $this->loyalty->recordEvent(
            $tenantId,
            (int) $progress['id'],
            (int) $card['id'],
            (int) $progress['client_id'],
            'stamp',
            'manual',
            $cycle,
            null,
            $fullNote,
        );
        $this->loyalty->updateProgress(
            $tenantId,
            (int) $progress['id'],
            $nextStamps,
            (int) $progress['redemptions_count'],
            $ready,
            $ready ? $now : null,
            $now,
        );

        return $this->inspectQr($tenantId, $qrToken);
    }

    /** Admin/Staff: confirma el canje de una tarjeta completa y reinicia si tiene ciclos disponibles. @return array<string, mixed> */
    public function redeemByQr(int $tenantId, string $qrToken, ?string $validatedBy = null): array
    {
        $info = $this->inspectQr($tenantId, $qrToken);
        if (!$info['ready_to_redeem']) {
            throw new ConflictException('Esta tarjeta aún no está completa para canjear.', 'NOT_READY');
        }

        $progress = $this->loyalty->findProgressByQr($tenantId, $qrToken);
        $card = $info['card'];
        $cycle = (int) $progress['redemptions_count'] + 1;
        $nextRedemptions = $cycle;
        $actor = ($validatedBy !== null && trim($validatedBy) !== '') ? trim($validatedBy) : 'Administrador';

        $this->loyalty->recordEvent(
            $tenantId,
            (int) $progress['id'],
            (int) $card['id'],
            (int) $progress['client_id'],
            'redeem',
            'manual',
            $cycle,
            null,
            mb_substr('Canje confirmado: ' . (string) $card['reward_description'] . " · por {$actor}", 0, 240),
        );
        $this->loyalty->updateProgress(
            $tenantId,
            (int) $progress['id'],
            0,
            $nextRedemptions,
            false,
            null,
            $progress['last_stamped_at'],
        );

        return $this->inspectQr($tenantId, $qrToken);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function validateCard(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $serviceId = $v->int('service_id', required: true, min: 1);
        $title = $v->string('title', required: true, min: 2, max: 140);
        $stampsRequired = $v->int('stamps_required', required: true, min: 1, max: 50);
        $rewardDescription = $v->string('reward_description', required: true, min: 2, max: 200);
        $unlimited = $v->bool('unlimited_redemptions', default: false);
        $maxRedemptions = $unlimited || ($input['max_redemptions'] ?? '') === '' || ($input['max_redemptions'] ?? null) === null
            ? null
            : $v->int('max_redemptions', required: false, min: 1, max: 1000);
        $validationMode = $v->in('validation_mode', ['auto', 'manual']) ?? 'auto';
        $stampIconType = $v->in('stamp_icon_type', ['check', 'preset', 'custom']) ?? 'check';
        $stampIconValue = $v->string('stamp_icon_value', max: 255);
        $isActive = $v->bool('is_active', default: true);
        $v->validate();

        if ($this->services->find($tenantId, (int) $serviceId) === null) {
            throw new ValidationException(['service_id' => 'El servicio seleccionado no existe.']);
        }
        if ($stampIconType === 'preset' && !in_array((string) $stampIconValue, self::PRESET_ICONS, true)) {
            $stampIconValue = 'star';
        }
        if ($stampIconType === 'check') {
            $stampIconValue = null;
        }
        if ($stampIconType === 'custom' && ($stampIconValue === null || trim($stampIconValue) === '')) {
            throw new ValidationException(['stamp_icon_value' => 'Sube una imagen para el sello personalizado.']);
        }

        return [
            'service_id'         => $serviceId,
            'title'              => $title,
            'stamps_required'    => $stampsRequired,
            'reward_description' => $rewardDescription,
            'max_redemptions'    => $maxRedemptions,
            'validation_mode'    => $validationMode,
            'stamp_icon_type'    => $stampIconType,
            'stamp_icon_value'   => $stampIconValue,
            'is_active'          => $isActive ? 1 : 0,
        ];
    }
}
