<?php

namespace App\DataDisk\Rules;

use App\Frame\DateCards\Decoration;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * `date_cards.off`: names of date cards, as docs/ARCHITECTURE.md section 11 lists them.
 */
class DateCardNames implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        foreach ($value as $index => $name) {
            $position = $index + 1;

            if (! is_string($name) || Decoration::tryFrom($name) === null) {
                $fail(KnownDateCard::message("Item {$position} of {$attribute}", $name));
            }
        }
    }
}
