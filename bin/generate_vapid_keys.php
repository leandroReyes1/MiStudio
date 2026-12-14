#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Genera llaves VAPID (P-256 / prime256v1) para Web Push y las guarda
 * automáticamente en .env si aún no existen.
 *
 * Uso:
 *   php bin/generate_vapid_keys.php
 *   php bin/generate_vapid_keys.php --force
 */

$root = dirname(__DIR__);
$envPath = $root . DIRECTORY_SEPARATOR . '.env';
$force = in_array('--force', $argv ?? [], true);

$envContent = is_file($envPath) ? (string) file_get_contents($envPath) : '';

$hasPublic = preg_match('/^\s*VAPID_PUBLIC_KEY\s*=\s*\S+/m', $envContent) === 1;
$hasPrivate = preg_match('/^\s*VAPID_PRIVATE_KEY\s*=\s*\S+/m', $envContent) === 1;

if ($hasPublic && $hasPrivate && !$force) {
    echo "Las llaves VAPID ya existen en .env (usa --force para regenerarlas).\n";
    exit(0);
}

$ecCfg = [
    'curve_name'       => 'prime256v1',
    'private_key_type' => OPENSSL_KEYTYPE_EC,
];
foreach (array_filter([
    getenv('OPENSSL_CONF') ?: null,
    dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
    dirname(PHP_BINARY) . '/openssl.cnf',
    '/etc/ssl/openssl.cnf',
    '/usr/lib/ssl/openssl.cnf',
]) as $cnf) {
    if (is_file($cnf)) {
        $ecCfg['config'] = $cnf;
        break;
    }
}
$key = openssl_pkey_new($ecCfg);
if ($key === false) {
    fwrite(STDERR, "Error: OpenSSL no pudo generar la llave EC prime256v1.\n");
    exit(1);
}

$details = openssl_pkey_get_details($key);
if (!is_array($details) || empty($details['ec']['x']) || empty($details['ec']['y']) || empty($details['ec']['d'])) {
    fwrite(STDERR, "Error: No se pudieron extraer los componentes EC.\n");
    exit(1);
}

$b64u = static fn (string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

$x = str_pad((string) $details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
$y = str_pad((string) $details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
$d = str_pad((string) $details['ec']['d'], 32, "\x00", STR_PAD_LEFT);

$publicKey = $b64u("\x04" . $x . $y);
$privateKey = $b64u($d);
$subject = 'mailto:contacto@mistudio.style';

$setEnvVar = static function (string $content, string $name, string $value): string {
    $pattern = '/^\s*' . preg_quote($name, '/') . '\s*=.*$/m';
    $line = "{$name}={$value}";
    if (preg_match($pattern, $content) === 1) {
        return (string) preg_replace($pattern, $line, $content, 1);
    }
    $suffix = ($content !== '' && !str_ends_with($content, "\n")) ? "\n" : '';

    return $content . $suffix . $line . "\n";
};

$envContent = $setEnvVar($envContent, 'VAPID_PUBLIC_KEY', $publicKey);
$envContent = $setEnvVar($envContent, 'VAPID_PRIVATE_KEY', $privateKey);
if (preg_match('/^\s*VAPID_SUBJECT\s*=\s*\S+/m', $envContent) !== 1) {
    $envContent = $setEnvVar($envContent, 'VAPID_SUBJECT', $subject);
}

if (file_put_contents($envPath, $envContent) === false) {
    fwrite(STDERR, "Error: No se pudo escribir en {$envPath}\n");
    exit(1);
}

echo "Llaves VAPID generadas y guardadas en .env:\n";
echo "VAPID_PUBLIC_KEY={$publicKey}\n";
echo "VAPID_PRIVATE_KEY=(guardada en .env)\n";
echo "VAPID_SUBJECT={$subject}\n";
