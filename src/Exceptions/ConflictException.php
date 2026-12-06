<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Regla de negocio violada: horario ocupado, transición inválida, duplicado... */
final class ConflictException extends AppException
{
    /** @param array<string, mixed> $details */
    public function __construct(string $message, string $errorCode = 'CONFLICT', array $details = [])
    {
        parent::__construct($message, 409, $errorCode, $details);
    }
}
