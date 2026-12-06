<?php

declare(strict_types=1);

namespace App\Support;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/** Renderizador mínimo de plantillas PHP (src/Views). */
final class View
{
    public function __construct(private readonly string $path)
    {
    }

    /** @param array<string, mixed> $data */
    public function render(ResponseInterface $response, string $template, array $data = []): ResponseInterface
    {
        $file = $this->path . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("Vista no encontrada: {$template}");
        }

        $data['e'] = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        $html = (static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                include $__file;

                return (string) ob_get_clean();
            } catch (Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        })($file, $data);

        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }
}
