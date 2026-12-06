<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Encriptación autenticada AES-256-GCM para resguardar credenciales OAuth de cada negocio.
 */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private readonly string $key;

    public function __construct(string $secret)
    {
        $this->key = hash('sha256', $secret !== '' ? $secret : 'mistudio-fallback-secret', true);
    }

    public function encrypt(?string $plaintext): ?string
    {
        if ($plaintext === null || $plaintext === '') {
            return null;
        }

        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) {
            throw new RuntimeException('No se pudo encriptar el valor.');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    public function decrypt(?string $encoded): ?string
    {
        if ($encoded === null || $encoded === '') {
            return null;
        }

        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }

        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);

        $plain = openssl_decrypt($ciphertext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        return $plain === false ? null : $plain;
    }
}
