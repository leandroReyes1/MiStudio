<?php

declare(strict_types=1);

/**
 * Configuración de conexión PDO / MySQL.
 *
 * Nota: ATTR_EMULATE_PREPARES = false => sentencias preparadas reales en el
 * servidor. Consecuencia: un mismo placeholder con nombre NO puede repetirse
 * dentro de una consulta (usa :tenant_id una sola vez o alias distintos).
 */

$env = static fn (string $key, mixed $default = null): mixed => $_ENV[$key] ?? $_SERVER[$key] ?? (getenv($key) !== false ? getenv($key) : $default);

return [
    'driver'    => 'mysql',
    'host'      => (string) $env('DB_HOST', '127.0.0.1'),
    'port'      => (int) $env('DB_PORT', 3306),
    'database'  => (string) $env('DB_DATABASE', 'citas_saas'),
    'username'  => (string) $env('DB_USERNAME', 'root'),
    'password'  => (string) $env('DB_PASSWORD', ''),
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'timezone'  => (string) $env('DB_TIMEZONE', '-06:00'),
    'options'   => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
        PDO::ATTR_PERSISTENT         => false,
    ],
];
