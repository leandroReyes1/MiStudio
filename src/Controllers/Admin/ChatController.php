<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\ChatService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ChatController extends Controller
{
    public function __construct(private readonly ChatService $chat)
    {
    }

    /** GET /api/admin/chats/inbox */
    public function inbox(Request $request, Response $response): Response
    {
        $qp = $request->getQueryParams();
        $q = is_string($qp['q'] ?? null) ? trim($qp['q']) : null;
        $onlyUnread = ($qp['unread'] ?? '0') === '1';

        return $this->json(
            $response,
            $this->chat->inboxForAdmin($this->tenantId($request), $q, $onlyUnread),
        );
    }

    /** GET /api/admin/chat/unread */
    public function unread(Request $request, Response $response): Response
    {
        return $this->json($response, $this->chat->unreadSummaryForAdmin($this->tenantId($request)));
    }

    /** GET /api/admin/clients/{id}/chat
     *  @param array<string, string> $args */
    public function index(Request $request, Response $response, array $args): Response
    {
        $markRead = ($request->getQueryParams()['mark_read'] ?? '1') !== '0';

        return $this->json(
            $response,
            $this->chat->getAdminThread($this->tenantId($request), $this->routeId($args), $markRead),
        );
    }

    /** POST /api/admin/clients/{id}/chat
     *  @param array<string, string> $args */
    public function store(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->chat->sendFromAdmin($this->tenantId($request), $this->routeId($args), $this->input($request)),
            201,
        );
    }
}
