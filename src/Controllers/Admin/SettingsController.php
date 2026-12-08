<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\OnboardingService;
use App\Services\TenantMediaService;
use App\Services\TenantSettingsService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;

final class SettingsController extends Controller
{
    public function __construct(
        private readonly TenantSettingsService $settings,
        private readonly TenantMediaService $media,
        private readonly OnboardingService $onboarding,
    ) {
    }

    /** POST /api/admin/subscription/cancel — Cancela la membresía del estudio actual (solo dueño/admin) */
    public function cancelSubscription(Request $request, Response $response): Response
    {
        return $this->json($response, $this->onboarding->cancelOwnSubscription($this->tenantId($request)));
    }

    /** GET /api/admin/settings */
    public function show(Request $request, Response $response): Response
    {
        return $this->json($response, $this->settings->get($this->tenantId($request)));
    }

    /** PUT /api/admin/settings */
    public function update(Request $request, Response $response): Response
    {
        return $this->json($response, $this->settings->update($this->tenantId($request), $this->input($request)));
    }

    /** PUT /api/admin/settings/schedules */
    public function updateSchedules(Request $request, Response $response): Response
    {
        return $this->json($response, $this->settings->updateSchedules($this->tenantId($request), $this->input($request)));
    }

    /** POST /api/admin/welcome/seen */
    public function markWelcomeSeen(Request $request, Response $response): Response
    {
        return $this->json($response, $this->settings->markWelcomeSeen($this->tenantId($request)));
    }

    /** PUT /api/admin/settings/closure */
    public function updateClosure(Request $request, Response $response): Response
    {
        return $this->json($response, $this->settings->updateClosure($this->tenantId($request), $this->input($request)));
    }

    /**
     * POST /api/admin/settings/logo  (multipart/form-data, campo "file")
     *
     * @param array<string, string> $args
     */
    public function uploadImage(Request $request, Response $response, array $args): Response
    {
        $file = $request->getUploadedFiles()['file'] ?? null;

        return $this->json($response, $this->media->store(
            $this->tenantId($request),
            $args['kind'],
            $file instanceof UploadedFileInterface ? $file : null,
        ));
    }

    /**
     * DELETE /api/admin/settings/logo
     *
     * @param array<string, string> $args
     */
    public function deleteImage(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->media->remove($this->tenantId($request), $args['kind']));
    }
}
