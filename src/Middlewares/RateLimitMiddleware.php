<?php

declare(strict_types=1);

namespace App\Middlewares;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ResponseFactory;

/**
 * Rate-limiter ligero por IP basado en ventana deslizante con flock().
 * Protege endpoints públicos críticos (onboarding, pruebas gratuitas, OTP) contra abuso automatizado.
 */
final class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly string $bucket,
        private readonly int $maxAttempts,
        private readonly int $windowSeconds,
        private readonly string $message = 'Demasiados intentos desde tu conexión. Intenta de nuevo más tarde.',
        private readonly ?ResponseFactoryInterface $responseFactory = null,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $ip = self::clientIp($request);
        $now = time();
        $cutoff = $now - $this->windowSeconds;

        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'mistudio_ratelimit';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $this->bucket . '|' . $ip) . '.json';
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return $handler->handle($request);
        }

        $blocked = false;
        $retryAfter = $this->windowSeconds;

        try {
            @flock($fp, LOCK_EX);
            $raw = stream_get_contents($fp);
            $hits = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($hits)) {
                $hits = [];
            }

            $hits = array_values(array_filter(
                $hits,
                static fn (mixed $ts): bool => is_int($ts) && $ts > $cutoff,
            ));

            if (count($hits) >= $this->maxAttempts) {
                $blocked = true;
                $oldest = (int) min($hits);
                $retryAfter = max(1, ($oldest + $this->windowSeconds) - $now);
            } else {
                $hits[] = $now;
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string) json_encode($hits));
            }
        } finally {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }

        if ($blocked) {
            $factory = $this->responseFactory ?? new ResponseFactory();
            $response = $factory->createResponse(429);
            $response->getBody()->write((string) json_encode([
                'error' => [
                    'code'    => 'RATE_LIMITED',
                    'message' => $this->message,
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $response
                ->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->withHeader('Retry-After', (string) $retryAfter);
        }

        return $handler->handle($request);
    }

    public static function clientIp(ServerRequestInterface $request): string
    {
        $cfIp = trim($request->getHeaderLine('CF-Connecting-IP'));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
            return $cfIp;
        }

        $xff = trim($request->getHeaderLine('X-Forwarded-For'));
        if ($xff !== '') {
            $first = trim(explode(',', $xff)[0]);
            if ($first !== '' && filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }

        $server = $request->getServerParams();
        $remote = isset($server['REMOTE_ADDR']) ? trim((string) $server['REMOTE_ADDR']) : '';

        return $remote !== '' ? $remote : 'unknown';
    }
}
