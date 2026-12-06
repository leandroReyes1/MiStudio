<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Excepción de dominio que se traduce a una respuesta JSON controlada
 * (JsonExceptionMiddleware). Todo lo que NO herede de aquí es un error
 * inesperado y lo maneja el ErrorMiddleware de Slim.
 */
class AppException extends RuntimeException
{
    /** @param array<string, mixed> $details */
    public function __construct(
        string $message,
        private readonly int $status = 400,
        private readonly string $errorCode = 'BAD_REQUEST',
        private readonly array $details = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->details;
    }
}
