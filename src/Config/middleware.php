<?php

declare(strict_types=1);

use App\Middlewares\CsrfOriginMiddleware;
use App\Middlewares\JsonExceptionMiddleware;
use App\Middlewares\MockTenantMiddleware;
use App\Middlewares\SecurityHeadersMiddleware;
use Slim\App;

/**
 * Pila de middlewares. En Slim el ÚLTIMO agregado es el PRIMERO en ejecutarse:
 *   SecurityHeaders -> ErrorMiddleware -> Routing -> JsonException -> BodyParsing -> CsrfOrigin -> MockTenant -> Ruta
 */
return static function (App $app): void {
    $settings = $app->getContainer()->get('settings');

    // Aislamiento por tenant: publica tenant_id / tenant / user_role en el Request.
    $app->add(MockTenantMiddleware::class);

    // Protección CSRF basada en Origin/Referer (exenta webhooks de Mercado Pago y API keys).
    $app->add(CsrfOriginMiddleware::class);

    // Decodifica JSON y form-urlencoded en $request->getParsedBody().
    $app->addBodyParsingMiddleware();

    // Errores de dominio (422, 404, 409, 403) -> JSON uniforme.
    $app->add(JsonExceptionMiddleware::class);

    $app->addRoutingMiddleware();

    // Errores inesperados: JSON automáticamente cuando el cliente envía Accept: application/json.
    $app->addErrorMiddleware(
        displayErrorDetails: (bool) $settings['app']['debug'],
        logErrors: true,
        logErrorDetails: true,
    );

    // Cabeceras globales de seguridad, CSP, anti-caché en rutas privadas y bloqueo de path traversal.
    $app->add(SecurityHeadersMiddleware::class);
};
