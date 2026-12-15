<?php

declare(strict_types=1);

/**
 * Configuración general de la aplicación, leída desde .env.
 */

$env = static fn (string $key, mixed $default = null): mixed => $_ENV[$key] ?? $_SERVER[$key] ?? (getenv($key) !== false ? getenv($key) : $default);
$bool = static fn (string $key, bool $default = false): bool
    => filter_var($env($key, $default), FILTER_VALIDATE_BOOLEAN);

$appEnv = (string) $env('APP_ENV', 'production');
$isDev = $appEnv !== 'production';
$defaultTenant = $env('DEFAULT_TENANT_ID', '');
$basePath = rtrim((string) $env('APP_BASE_PATH', ''), '/');

$rawAppUrl = rtrim((string) $env('APP_URL', ''), '/');
if ($rawAppUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        ? 'https'
        : 'http';
    $rawAppUrl = $scheme . '://' . $_SERVER['HTTP_HOST'];
}
$appUrl = $rawAppUrl !== '' ? $rawAppUrl : 'https://mistudio.style';

$mpRedirectUri = trim((string) $env('MP_REDIRECT_URI', ''));
if ($mpRedirectUri === '') {
    $mpRedirectUri = $appUrl . $basePath . '/api/mp/oauth/callback';
}
$mpWebhookUrl = trim((string) $env('MP_WEBHOOK_URL', ''));
if ($mpWebhookUrl === '') {
    $mpWebhookUrl = $appUrl . $basePath . '/api/mp/webhooks';
}

return [
    'app' => [
        'name'      => (string) $env('APP_NAME', 'MiStudio'),
        'env'       => $appEnv,
        'debug'     => $isDev && $bool('APP_DEBUG'),
        'url'       => $appUrl,
        'timezone'  => (string) $env('APP_TIMEZONE', 'America/Mexico_City'),
        'currency'  => (string) $env('APP_CURRENCY', 'MXN'),
        'base_path' => $basePath,
    ],

    'tenant' => [
        'base_domain'           => strtolower(ltrim((string) $env('TENANT_BASE_DOMAIN', 'mistudio.style'), '.')),
        // Cuando TENANT_SUBDOMAINS=true, cada estudio usa https://{slug}.mistudio.style y /admin.
        'use_subdomains'        => $bool('TENANT_SUBDOMAINS', false),
        // El tenant por defecto SOLO aplica fuera de producción.
        'default_tenant_id'     => ($isDev && $defaultTenant !== '') ? (int) $defaultTenant : null,
        'allow_header_override' => $isDev && $bool('TENANT_HEADER_OVERRIDE'),
        'reserved_subdomains'   => ['www', 'app', 'api', 'admin', 'mail', 'static', 'control', 'superadmin'],
    ],

    'superadmin' => [
        'subdomain' => strtolower(trim((string) $env('SUPERADMIN_SUBDOMAIN', 'control'))),
        'emails'    => array_values(array_filter(array_map(
            static fn (string $e): string => strtolower(trim($e)),
            explode(',', (string) $env('SUPERADMIN_EMAILS', '')),
        ))),
    ],

    'booking' => [
        'slot_interval'      => max(5, (int) $env('BOOKING_SLOT_INTERVAL', 15)),
        'min_notice_minutes' => max(0, (int) $env('BOOKING_MIN_NOTICE_MINUTES', 30)),
        'max_days_ahead'     => max(1, (int) $env('BOOKING_MAX_DAYS_AHEAD', 60)),
        'country_code'       => (string) $env('DEFAULT_COUNTRY_CODE', '52'),
    ],

    'jwt' => [
        'secret' => (string) $env('JWT_SECRET', ''),
        'algo'   => (string) $env('JWT_ALGO', 'HS256'),
        'issuer' => (string) $env('JWT_ISSUER', ''),
    ],

    'client_auth' => [
        'google_client_id'     => trim((string) $env('GOOGLE_CLIENT_ID', '')),
        'google_client_secret' => trim((string) $env('GOOGLE_CLIENT_SECRET', '')),
        'google_redirect_uri'  => trim((string) $env('GOOGLE_REDIRECT_URI', '')) ?: ($appUrl . $basePath . '/api/client-auth/google/callback'),
        'jwt_secret'           => (string) $env('CLIENT_JWT_SECRET', ''),
        'session_ttl_days'     => max(1, min(90, (int) $env('CLIENT_SESSION_TTL_DAYS', 30))),
        'jwks_cache'           => dirname(__DIR__, 2) . '/var/cache/google_jwks.json',
        'handoff_cache_dir'    => dirname(__DIR__, 2) . '/var/cache/client_oauth_used',
    ],

    'crypto' => [
        'key' => (string) $env('APP_ENCRYPTION_KEY', (string) $env('JWT_SECRET', 'mistudio-default-key')),
    ],

    'mp' => [
        'app_id'                 => (string) $env('MP_APP_ID', ''),
        'public_key'             => (string) ($env('MP_SUBSCRIPTION_PUBLIC_KEY', '') ?: $env('MP_PUBLIC_KEY', '')),
        'access_token'           => (string) ($env('MP_SUBSCRIPTION_ACCESS_TOKEN', '') ?: ($env('MERCADOPAGO_ACCESS_TOKEN', '') ?: $env('MP_ACCESS_TOKEN', ''))),
        'client_secret'          => (string) $env('MP_CLIENT_SECRET', ''),
        'redirect_uri'           => $mpRedirectUri,
        'webhook_url'            => $mpWebhookUrl,
        'webhook_secret'         => (string) ($env('MERCADOPAGO_WEBHOOK_SECRET', '') ?: $env('MP_WEBHOOK_SECRET', '')),
        'integrator_id'          => trim((string) $env('MP_INTEGRATOR_ID', '')),
        'subscription_price'     => max(1.0, (float) $env('MP_SUBSCRIPTION_PRICE', 10.00)),
        'subscription_plan_name' => (string) $env('MP_SUBSCRIPTION_PLAN_NAME', 'MiStudio Plus'),
        'marketplace_fee_pct'    => max(0.0, min(30.0, (float) $env('MP_MARKETPLACE_FEE_PCT', 0))),
        'test_payer_email'       => trim((string) $env('MP_TEST_PAYER_EMAIL', '')),
    ],

    'auth_api' => [
        'url'           => rtrim((string) $env('AUTH_API_URL', ''), '/'),
        'client_id'     => (string) $env('AUTH_CLIENT_ID', ''),
        'client_secret' => (string) $env('AUTH_CLIENT_SECRET', ''),
        'jwks_url'      => (string) $env('AUTH_JWKS_URL', ''),
        'jwks_cache'    => dirname(__DIR__, 2) . '/var/cache/id_jwks.json',
        'service_key'   => (string) ($env('SUPERADMIN_API_KEY', '') ?: $env('AUTH_API_SERVICE_KEY', '')),
    ],

    'mail' => [
        'host'         => trim((string) $env('MAIL_HOST', '')),
        'port'         => max(1, (int) $env('MAIL_PORT', 465)),
        'encryption'   => strtolower(trim((string) $env('MAIL_ENCRYPTION', 'ssl'))),
        'username'     => trim((string) $env('MAIL_USERNAME', '')),
        'password'     => (string) $env('MAIL_PASSWORD', ''),
        'from_address' => (string) $env('MAIL_FROM_ADDRESS', 'contacto@mistudio.style'),
        'from_name'    => (string) $env('MAIL_FROM_NAME', 'MiStudio'),
        'log_path'     => dirname(__DIR__, 2) . '/var/mail',
    ],

    'turnstile' => [
        'site_key'   => trim((string) $env('TURNSTILE_SITE_KEY', '')),
        'secret_key' => trim((string) $env('TURNSTILE_SECRET_KEY', '')),
    ],

    'vapid' => [
        'public_key'  => trim((string) $env('VAPID_PUBLIC_KEY', '')),
        'private_key' => trim((string) $env('VAPID_PRIVATE_KEY', '')),
        'subject'     => trim((string) $env('VAPID_SUBJECT', 'mailto:contacto@mistudio.style')),
    ],

    'views' => [
        'path' => dirname(__DIR__) . '/Views',
    ],

    'paths' => [
        'public' => dirname(__DIR__, 2) . '/public',
    ],
];
