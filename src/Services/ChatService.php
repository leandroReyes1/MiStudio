<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Repositories\ChatRepository;
use App\Repositories\ClientRepository;
use App\Repositories\TenantRepository;
use App\Support\Validator;

/** Chat directo entre el negocio (Admin) y sus clientes (Portal), con expiración automática. */
final class ChatService
{
    public function __construct(
        private readonly ChatRepository $chat,
        private readonly ClientRepository $clients,
        private readonly TenantRepository $tenants,
    ) {
    }

    /** @return array<string, mixed> */
    public function getClientThread(int $tenantId, int $clientId, bool $markRead = true): array
    {
        $retentionDays = $this->purgeAndGetRetention($tenantId);

        if ($markRead) {
            $this->chat->markReadFromSender($tenantId, $clientId, 'admin');
        }

        return [
            'messages'       => $this->chat->listThread($tenantId, $clientId),
            'unread_count'   => $this->chat->unreadCountFromSender($tenantId, $clientId, 'admin'),
            'retention_days' => $retentionDays,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function sendFromClient(int $tenantId, int $clientId, array $input): array
    {
        $retentionDays = $this->purgeAndGetRetention($tenantId);

        $v = new Validator($input);
        $message = $v->string('message', required: true, max: 1500, min: 1);
        $v->validate();

        $this->chat->markReadFromSender($tenantId, $clientId, 'admin');

        return [
            'message'        => $this->chat->create($tenantId, $clientId, 'client', (string) $message),
            'retention_days' => $retentionDays,
        ];
    }

    /** @return array<string, mixed> */
    public function getAdminThread(int $tenantId, int $clientId, bool $markRead = true): array
    {
        $client = $this->clients->find($tenantId, $clientId)
            ?? throw new NotFoundException('El cliente no existe.');

        $retentionDays = $this->purgeAndGetRetention($tenantId);

        if ($markRead) {
            $this->chat->markReadFromSender($tenantId, $clientId, 'client');
        }

        return [
            'client' => [
                'id'    => (int) $client['id'],
                'name'  => $client['name'],
                'phone' => $client['phone'],
                'email' => $client['email'],
            ],
            'messages'       => $this->chat->listThread($tenantId, $clientId),
            'unread_count'   => $this->chat->unreadCountFromSender($tenantId, $clientId, 'client'),
            'retention_days' => $retentionDays,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function sendFromAdmin(int $tenantId, int $clientId, array $input): array
    {
        $this->clients->find($tenantId, $clientId)
            ?? throw new NotFoundException('El cliente no existe.');

        $retentionDays = $this->purgeAndGetRetention($tenantId);

        $v = new Validator($input);
        $message = $v->string('message', required: true, max: 1500, min: 1);
        $v->validate();

        $this->chat->markReadFromSender($tenantId, $clientId, 'client');

        return [
            'message'        => $this->chat->create($tenantId, $clientId, 'admin', (string) $message),
            'retention_days' => $retentionDays,
        ];
    }

    /** @return array{total: int, by_client: array<int, int>} */
    public function unreadSummaryForAdmin(int $tenantId): array
    {
        $this->purgeAndGetRetention($tenantId);

        return $this->chat->unreadSummaryForAdmin($tenantId);
    }

    private function purgeAndGetRetention(int $tenantId): int
    {
        $tenant = $this->tenants->findById($tenantId);
        $days = TenantSettingsService::normalizeRetentionDays($tenant['chat_retention_days'] ?? 7);
        $this->chat->purgeExpired($tenantId, $days);

        return $days;
    }
}
