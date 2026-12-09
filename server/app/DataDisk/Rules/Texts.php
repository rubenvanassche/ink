<?php

namespace App\DataDisk\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * A list of short texts, such as the waste types of `garbage.ignore`.
 */
class Texts implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        foreach ($value as $index => $text) {
            $position = $index + 1;

            if (! is_string($text) || trim($text) === '') {
                $fail("Item {$position} of {$attribute} must be text.");
            }
        }
    }
}
