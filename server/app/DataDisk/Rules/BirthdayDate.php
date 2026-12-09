<?php

namespace App\DataDisk\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * A birthday is `YYYY-MM-DD` with the birth year, or `MM-DD` without it.
 */
class BirthdayDate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^(?:(\d{4})-)?(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            $fail(':attribute must be a date such as 1950-01-20, or 01-20 without the year.');

            return;
        }

        $year = $parts[1] === '' ? 2000 : (int) $parts[1];

        if (checkdate((int) $parts[2], (int) $parts[3], $year)) {
            return;
        }

        $fail(':attribute is not a real date: :input.');
    }
}
