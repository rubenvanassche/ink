<?php

namespace App\DataDisk\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * The `entity` of a calendar: one Home Assistant calendar entity id, or a list of them.
 */
class CalendarEntities implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $entities = is_array($value) && array_is_list($value) ? $value : [$value];

        if ($entities === []) {
            $fail(':attribute needs at least one calendar entity id.');

            return;
        }

        foreach ($entities as $entity) {
            if (is_string($entity) && preg_match('/^calendar\.[a-z0-9_]+$/', $entity) === 1) {
                continue;
            }

            $shown = is_scalar($entity) ? (string) $entity : gettype($entity);

            $fail(":attribute must be a calendar entity id such as calendar.thuis, or a list of them, not \"{$shown}\".");

            return;
        }
    }
}
