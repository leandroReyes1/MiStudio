<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middlewares\RateLimitMiddleware;
use App\Services\OnboardingService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Onboarding B2B: registro de estética, verificación OTP, pago de suscripción y cuentas de cortesía. */
final class OnboardingController extends Controller
{
    public function __construct(private readonly OnboardingService $onboarding)
    {
    }

    /** GET /api/onboarding/config */
    public function config(Request $request, Response $response): Response
    {
        return $this->json($response, $this->onboarding->publicConfig());
    }

    /** POST /api/onboarding/register */
    public function register(Request $request, Response $response): Response
    {
        return $this->json(
            $response,
            $this->onboarding->startRegistration($this->input($request), RateLimitMiddleware::clientIp($request)),
            201,
        );
    }

    /** POST /api/onboarding/renew/start */
    public function startRenewal(Request $request, Response $response): Response
    {
        return $this->json($response, $this->onboarding->startRenewal($this->input($request)));
    }

    /** POST /api/onboarding/{id}/verify-otp
     *  @param array<string, string> $args */
    public function verifyOtp(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->onboarding->verifyOtp($this->routeId($args), $this->input($request)));
    }

    /** POST /api/onboarding/{id}/resend-otp
     *  @param array<string, string> $args */
    public function resendOtp(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->onboarding->resendOtp($this->routeId($args)));
    }

    /** PATCH /api/onboarding/{id}/plan
     *  @param array<string, string> $args */
    public function selectPlan(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->onboarding->selectPlan($this->routeId($args), $this->input($request)));
    }

    /** POST /api/onboarding/{id}/pay/subscription
     *  @param array<string, string> $args */
    public function paySubscription(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->onboarding->payWithCardSubscription($this->routeId($args), $this->input($request)));
    }

    /** POST /api/onboarding/{id}/pay/preapproval-checkout
     *  @param array<string, string> $args */
    public function createPreapprovalCheckout(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->onboarding->createRecurringCheckout($this->routeId($args), $this->input($request)));
    }

    /** POST /api/onboarding/{id}/pay/preapproval-sync
     *  @param array<string, string> $args */
    public function syncPreapprovalCheckout(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->onboarding->syncRecurringCheckout($this->routeId($args), $this->input($request)));
    }

    /** POST /api/onboarding/{id}/start-trial
     *  @param array<string, string> $args */
    public function startTrial(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->onboarding->activateFreeTrial($this->routeId($args), $this->input($request), RateLimitMiddleware::clientIp($request)),
        );
    }

    /** POST /api/onboarding/{id}/pay/spei
     *  @param array<string, string> $args */
    public function paySpei(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->onboarding->payWithSpei($this->routeId($args), $this->input($request)));
    }

    /** GET /api/onboarding/{id}/status
     *  @param array<string, string> $args */
    public function status(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->onboarding->status($this->routeId($args)));
    }

    /** POST /api/platform/courtesy-provision */
    public function provisionCourtesy(Request $request, Response $response): Response
    {
        $key = $request->getHeaderLine('X-Service-Key') ?: null;

        return $this->json($response, $this->onboarding->provisionCourtesy($this->input($request), $key), 201);
    }

    /** PATCH /api/platform/tenants/{id}/subscription-status
     *  @param array<string, string> $args */
    public function updateSubscriptionStatus(Request $request, Response $response, array $args): Response
    {
        $key = $request->getHeaderLine('X-Service-Key') ?: null;

        return $this->json(
            $response,
            $this->onboarding->updateSubscriptionStatusBySuperAdmin($this->routeId($args), $this->input($request), $key),
        );
    }
}
