<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Construye URLs canónicas por estudio soportando ambos modos:
 *  - Subdominios (producción con TENANT_SUBDOMAINS=true):
 *      Cliente: https://{slug}.mistudio.style
 *      Admin:   https://{slug}.mistudio.style/admin
 *      Login:   https://{slug}.mistudio.style/login
 *  - Rutas limpias (desarrollo local sin DNS wildcard):
 *      Cliente: {appUrl}/{slug}
 *      Admin:   {appUrl}/{slug}/admin
 *      Login:   {appUrl}/{slug}/login
 */
final class StudioUrl
{
    public static function scheme(string $appUrl, bool $preferHttps = true): string
    {
        $parsed = strtolower((string) (parse_url($appUrl, PHP_URL_SCHEME) ?: ''));
        if ($parsed === 'https' || $parsed === 'http') {
            return $parsed;
        }

        return $preferHttps ? 'https' : 'http';
    }

    public static function publicUrl(
        string $slug,
        string $appUrl,
        string $basePath,
        string $baseDomain,
        bool $useSubdomains,
        bool $relativeWhenPathMode = false,
    ): string {
        $cleanSlug = strtolower(trim($slug));
        $cleanDomain = strtolower(ltrim(trim($baseDomain), '.'));
        if ($useSubdomains && $cleanSlug !== '' && $cleanDomain !== '') {
            $scheme = self::scheme($appUrl);

            return "{$scheme}://{$cleanSlug}.{$cleanDomain}";
        }

        $prefix = $relativeWhenPathMode
            ? rtrim($basePath, '/')
            : (rtrim($appUrl, '/') . rtrim($basePath, '/'));

        return "{$prefix}/{$cleanSlug}";
    }

    public static function adminUrl(
        string $slug,
        string $appUrl,
        string $basePath,
        string $baseDomain,
        bool $useSubdomains,
        bool $relativeWhenPathMode = false,
    ): string {
        return self::publicUrl($slug, $appUrl, $basePath, $baseDomain, $useSubdomains, $relativeWhenPathMode) . '/admin';
    }

    public static function loginUrl(
        string $slug,
        string $appUrl,
        string $basePath,
        string $baseDomain,
        bool $useSubdomains,
        bool $relativeWhenPathMode = false,
    ): string {
        return self::publicUrl($slug, $appUrl, $basePath, $baseDomain, $useSubdomains, $relativeWhenPathMode) . '/login';
    }
}
