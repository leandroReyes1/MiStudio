<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ValidationException;

/**
 * Validación compartida para horarios semanales (negocio y equipo).
 */
final class ScheduleValidator
{
    /**
     * @return list<array{day_of_week:int, start_time:string, end_time:string, break_start:?string, break_end:?string}>
     */
    public static function validate(mixed $items): array
    {
        if (!is_array($items) || !array_is_list($items)) {
            throw new ValidationException(['schedules' => 'Debe ser una lista de horarios.']);
        }

        $errors = [];
        $clean = [];
        $seenDays = [];

        foreach ($items as $i => $item) {
            if (!is_array($item)) {
                $errors["schedules.{$i}"] = 'Formato inválido.';
                continue;
            }

            $v = new Validator($item);
            $day = $v->int('day_of_week', required: true, min: 0, max: 6);
            $start = $v->time('start_time', required: true);
            $end = $v->time('end_time', required: true);
            $breakStart = $v->time('break_start');
            $breakEnd = $v->time('break_end');

            if ($day !== null) {
                if (isset($seenDays[$day])) {
                    $v->addError('day_of_week', 'Día repetido.');
                }
                $seenDays[$day] = true;
            }

            if ($start !== null && $end !== null && Time::toMinutes($end) <= Time::toMinutes($start)) {
                $v->addError('end_time', 'La hora de salida debe ser posterior a la de entrada.');
            }

            if (($breakStart === null) !== ($breakEnd === null)) {
                $v->addError('break_end', 'Indica inicio y fin del descanso, o ninguno.');
            } elseif ($breakStart !== null && $start !== null && $end !== null) {
                if (Time::toMinutes($breakEnd) <= Time::toMinutes($breakStart)) {
                    $v->addError('break_end', 'El fin del descanso debe ser posterior a su inicio.');
                } elseif (Time::toMinutes($breakStart) < Time::toMinutes($start) || Time::toMinutes($breakEnd) > Time::toMinutes($end)) {
                    $v->addError('break_start', 'El descanso debe estar dentro del horario laboral.');
                }
            }

            foreach ($v->errors() as $field => $message) {
                $errors["schedules.{$i}.{$field}"] = $message;
            }

            $clean[] = [
                'day_of_week' => (int) $day,
                'start_time'  => (string) $start,
                'end_time'    => (string) $end,
                'break_start' => $breakStart,
                'break_end'   => $breakEnd,
            ];
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        usort($clean, static fn (array $a, array $b): int => $a['day_of_week'] <=> $b['day_of_week']);

        return $clean;
    }
}
