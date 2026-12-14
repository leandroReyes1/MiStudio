<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\ReviewService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Gestión administrativa de comentarios y calificaciones del estudio. */
final class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews)
    {
    }

    /** GET /api/admin/reviews */
    public function index(Request $request, Response $response): Response
    {
        return $this->json(
            $response,
            $this->reviews->adminList($this->tenantId($request), $request->getQueryParams()),
        );
    }

    /** POST /api/admin/reviews/{id}/reply
     *  @param array<string, string> $args */
    public function reply(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->reviews->reply($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** PATCH /api/admin/reviews/{id}/visibility
     *  @param array<string, string> $args */
    public function visibility(Request $request, Response $response, array $args): Response
    {
        $input = $this->input($request);
        $isVisible = filter_var($input['is_visible'] ?? true, FILTER_VALIDATE_BOOLEAN);

        return $this->json(
            $response,
            $this->reviews->setVisibility($this->tenantId($request), $this->routeId($args), $isVisible),
        );
    }
}
