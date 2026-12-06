<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ValidationException;
use DateTimeImmutable;

/**
 * Validador minimalista: cada método devuelve el valor limpio (o null) y
 * acumula errores; validate() lanza ValidationException si hubo alguno.
 *
 *   $v = new Validator($input);
 *   $name = $v->string('name', required: true, max: 120);
 *   $v->validate();
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @param array<string, mixed> $data */
    public function __construct(private readonly array $data)
    {
    }

    public function has(string $field): bool
    {
        if (!array_key_exists($field, $this->data) || $this->data[$field] === null) {
            return false;
        }

        return !is_string($this->data[$field]) || trim($this->data[$field]) !== '';
    }

    public function string(string $field, bool $required = false, int $max = 255, int $min = 0): ?string
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = $this->data[$field];
        if (!is_scalar($value)) {
            return $this->fail($field, 'Debe ser texto.');
        }

        $value = trim((string) $value);
        $length = mb_strlen($value);

        if ($length < $min) {
            return $this->fail($field, "Debe tener al menos {$min} caracteres.");
        }
        if ($length > $max) {
            return $this->fail($field, "No puede exceder {$max} caracteres.");
        }

        return $value;
    }

    public function int(string $field, bool $required = false, ?int $min = null, ?int $max = null): ?int
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = filter_var($this->data[$field], FILTER_VALIDATE_INT);
        if ($value === false) {
            return $this->fail($field, 'Debe ser un número entero.');
        }
        if ($min !== null && $value < $min) {
            return $this->fail($field, "Debe ser mayor o igual a {$min}.");
        }
        if ($max !== null && $value > $max) {
            return $this->fail($field, "Debe ser menor o igual a {$max}.");
        }

        return $value;
    }

    public function decimal(string $field, bool $required = false, float $min = 0, float $max = PHP_FLOAT_MAX): ?float
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = $this->data[$field];
        if (!is_numeric($value)) {
            return $this->fail($field, 'Debe ser un número.');
        }

        $value = round((float) $value, 2);
        if ($value < $min || $value > $max) {
            return $this->fail($field, "Debe estar entre {$min} y {$max}.");
        }

        return $value;
    }

    public function bool(string $field, bool $default = false): bool
    {
        if (!$this->has($field)) {
            return $default;
        }

        $value = filter_var($this->data[$field], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($value === null) {
            $this->fail($field, 'Debe ser verdadero o falso.');

            return $default;
        }

        return $value;
    }

    /** Fecha estricta Y-m-d. */
    public function date(string $field, bool $required = false): ?string
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = (string) $this->data[$field];
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            return $this->fail($field, 'Fecha inválida (formato AAAA-MM-DD).');
        }

        return $value;
    }

    /** Hora "HH:MM" o "HH:MM:SS"; devuelve "HH:MM". */
    public function time(string $field, bool $required = false): ?string
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = (string) $this->data[$field];
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $value, $m)) {
            return $this->fail($field, 'Hora inválida (formato HH:MM).');
        }

        return "{$m[1]}:{$m[2]}";
    }

    public function hexColor(string $field, bool $required = false): ?string
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = trim((string) $this->data[$field]);
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return $this->fail($field, 'Color inválido (formato #RRGGBB).');
        }

        return strtoupper($value);
    }

    public function url(string $field, bool $required = false, int $max = 255): ?string
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = trim((string) $this->data[$field]);
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        if (filter_var($value, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true)) {
            return $this->fail($field, 'Debe ser una URL válida (http/https).');
        }
        if (mb_strlen($value) > $max) {
            return $this->fail($field, "No puede exceder {$max} caracteres.");
        }

        return $value;
    }

    /** @param list<string> $allowed */
    public function in(string $field, array $allowed, bool $required = false): ?string
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = (string) $this->data[$field];
        if (!in_array($value, $allowed, true)) {
            return $this->fail($field, 'Valor no permitido. Opciones: ' . implode(', ', $allowed) . '.');
        }

        return $value;
    }

    public function phone(string $field, bool $required = false, string $countryCode = '52'): ?string
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = Phone::normalize((string) $this->data[$field], $countryCode);

        return $value ?? $this->fail($field, 'Teléfono inválido (10 dígitos o con lada internacional).');
    }

    public function email(string $field, bool $required = false, int $max = 160): ?string
    {
        if (!$this->has($field)) {
            return $this->missing($field, $required);
        }

        $value = strtolower(trim((string) $this->data[$field]));
        if (mb_strlen($value) > $max || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return $this->fail($field, 'Escribe un correo electrónico válido.');
        }

        return $value;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @throws ValidationException */
    public function validate(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }

    private function missing(string $field, bool $required): null
    {
        if ($required) {
            $this->addError($field, 'Este campo es obligatorio.');
        }

        return null;
    }

    private function fail(string $field, string $message): null
    {
        $this->addError($field, $message);

        return null;
    }
}
