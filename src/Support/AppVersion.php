<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Resuelve la versión desplegada de MiStudio directamente desde .git (commit corto + contador de commits)
 * con caché ligero por commit en var/cache/app_version.json.
 * Al hacer `git pull` en el VPS, cambia automáticamente sin editar ningún número de versión a mano.
 */
final class AppVersion
{
    /** @return array{version: string, commit_count: int, updated_at: string} */
    public static function current(?string $basePath = null): array
    {
        $root = rtrim($basePath ?? dirname(__DIR__, 2), '/\\');
        $gitHash = self::readGitHash($root);

        if ($gitHash !== null) {
            $short = substr($gitHash, 0, 7);
            $cacheFile = $root . '/var/cache/app_version.json';

            if (is_file($cacheFile)) {
                $cached = json_decode((string) @file_get_contents($cacheFile), true);
                if (is_array($cached) && ($cached['full_hash'] ?? '') === $gitHash && isset($cached['commit_count'])) {
                    return [
                        'version'      => (string) ($cached['version'] ?? $short),
                        'commit_count' => max(1, (int) $cached['commit_count']),
                        'updated_at'   => (string) ($cached['updated_at'] ?? gmdate('c')),
                    ];
                }
            }

            $count = self::countCommits($root);
            $updatedAt = gmdate('c');
            $data = [
                'full_hash'    => $gitHash,
                'version'      => $short,
                'commit_count' => $count,
                'updated_at'   => $updatedAt,
            ];

            $dir = dirname($cacheFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents($cacheFile, (string) json_encode($data, JSON_UNESCAPED_SLASHES));

            return [
                'version'      => $short,
                'commit_count' => $count,
                'updated_at'   => $updatedAt,
            ];
        }

        // Respaldo si el servidor no tiene carpeta .git: firma por fecha de modificación de archivos clave.
        $mtimes = [];
        foreach (['src/Config/routes.php', 'public/assets/js/app.js', 'public/assets/js/admin.js', 'public/assets/js/portal.js'] as $rel) {
            $f = $root . '/' . $rel;
            $mtimes[] = is_file($f) ? (string) @filemtime($f) : '0';
        }

        return [
            'version'      => substr(md5(implode('|', $mtimes)), 0, 7),
            'commit_count' => 1,
            'updated_at'   => gmdate('c', (int) max(array_map('intval', $mtimes)) ?: time()),
        ];
    }

    private static function readGitHash(string $root): ?string
    {
        $headFile = $root . '/.git/HEAD';
        if (!is_file($headFile)) {
            return null;
        }

        $head = trim((string) @file_get_contents($headFile));
        if ($head === '') {
            return null;
        }

        if (str_starts_with($head, 'ref:')) {
            $ref = trim(substr($head, 4));
            $refFile = $root . '/.git/' . $ref;
            if (is_file($refFile)) {
                $h = trim((string) @file_get_contents($refFile));
                if (preg_match('/^[0-9a-f]{7,40}$/i', $h) === 1) {
                    return strtolower($h);
                }
            }

            $packed = $root . '/.git/packed-refs';
            if (is_file($packed)) {
                foreach (explode("\n", (string) @file_get_contents($packed)) as $line) {
                    $line = trim($line);
                    if ($line === '' || $line[0] === '#' || $line[0] === '^') {
                        continue;
                    }
                    $parts = preg_split('/\s+/', $line, 2);
                    if (isset($parts[1]) && $parts[1] === $ref && preg_match('/^[0-9a-f]{7,40}$/i', $parts[0]) === 1) {
                        return strtolower($parts[0]);
                    }
                }
            }

            return null;
        }

        return preg_match('/^[0-9a-f]{7,40}$/i', $head) === 1 ? strtolower($head) : null;
    }

    private static function countCommits(string $root): int
    {
        if (function_exists('shell_exec')) {
            $out = @shell_exec('git -c safe.directory=* -C ' . escapeshellarg($root) . ' rev-list --count HEAD 2>/dev/null');
            if (is_string($out) && ctype_digit(trim($out))) {
                $n = (int) trim($out);
                if ($n > 0) {
                    return $n;
                }
            }
        }

        $logFile = $root . '/.git/logs/HEAD';
        if (is_file($logFile)) {
            $lines = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines) && count($lines) > 0) {
                return count($lines);
            }
        }

        return 1;
    }
}
