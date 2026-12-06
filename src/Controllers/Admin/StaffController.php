<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\StaffService;
use App\Services\TenantMediaService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;

final class StaffController extends Controller
{
    public function __construct(
        private readonly StaffService $staff,
        private readonly TenantMediaService $media,
    ) {
    }

    public function index(Request $request, Response $response): Response
    {
        return $this->json($response, $this->staff->all($this->tenantId($request)));
    }

    /** @param array<string, string> $args */
    public function show(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->staff->get($this->tenantId($request), $this->routeId($args)));
    }

    public function store(Request $request, Response $response): Response
    {
        return $this->json($response, $this->staff->create($this->tenantId($request), $this->input($request)), 201);
    }

    /** @param array<string, string> $args */
    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->staff->update($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** @param array<string, string> $args */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->staff->delete($this->tenantId($request), $this->routeId($args)));
    }

    /** PUT /api/admin/staff/{id}/schedules  { "schedules": [...] }
     *  @param array<string, string> $args */
    public function updateSchedules(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->staff->updateSchedules($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** POST /api/admin/staff/{id}/avatar  (multipart/form-data, campo "file")
     *  @param array<string, string> $args */
    public function uploadAvatar(Request $request, Response $response, array $args): Response
    {
        $tenantId = $this->tenantId($request);
        $staffId = $this->routeId($args);
        $file = $request->getUploadedFiles()['file'] ?? null;

        $this->media->storeStaffAvatar($tenantId, $staffId, $file instanceof UploadedFileInterface ? $file : null);

        return $this->json($response, $this->staff->get($tenantId, $staffId));
    }

    /** DELETE /api/admin/staff/{id}/avatar
     *  @param array<string, string> $args */
    public function deleteAvatar(Request $request, Response $response, array $args): Response
    {
        $tenantId = $this->tenantId($request);
        $staffId = $this->routeId($args);

        $this->media->removeStaffAvatar($tenantId, $staffId);

        return $this->json($response, $this->staff->get($tenantId, $staffId));
    }

    /** POST /api/admin/staff/accounts  { "staff_id"?: int, "name"?: string, "email": string, "permissions"?: [...] } */
    public function createAccount(Request $request, Response $response): Response
    {
        return $this->json(
            $response,
            $this->staff->createAccount($this->tenantId($request), $this->input($request)),
            201,
        );
    }

    /** POST /api/admin/staff/{id}/access  { "email": "...", "permissions"?: [...] }
     *  @param array<string, string> $args */
    public function provisionAccess(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->staff->provisionAccess($this->tenantId($request), $this->routeId($args), $this->input($request)),
            201,
        );
    }

    /** PUT /api/admin/staff/{id}/permissions  { "permissions": [...] }
     *  @param array<string, string> $args */
    public function updatePermissions(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->staff->updatePermissions($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** PATCH /api/admin/staff/{id}/access-status  { "is_active": true|false }
     *  @param array<string, string> $args */
    public function updateAccessStatus(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->staff->updateAccessStatus($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }
}
