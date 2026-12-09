<?php

namespace App\DataDisk\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * An entity feeds one legend entry, so it may appear only once in the whole `calendars` list.
 */
class UniqueCalendarEntities implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        collect($value)
            ->flatMap(fn (mixed $calendar) => is_array($calendar) ? (array) ($calendar['entity'] ?? []) : [])
            ->filter(fn (mixed $entity) => is_string($entity))
            ->countBy()
            ->filter(fn (int $count) => $count > 1)
            ->keys()
            ->each(fn (string $entity) => $fail("The calendar entity {$entity} appears more than once in calendars."));
    }
}
