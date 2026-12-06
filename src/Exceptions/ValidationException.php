<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ValidationException extends AppException
{
    /** @param array<string, string> $errors campo => mensaje */
    public function __construct(array $errors, string $message = 'Los datos enviados no son válidos.')
    {
        parent::__construct($message, 422, 'VALIDATION_ERROR', $errors);
    }
}
