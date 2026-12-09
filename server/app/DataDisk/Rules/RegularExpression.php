<?php

namespace App\DataDisk\Rules;

use App\Calendar\EventRule;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class RegularExpression implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $error = EventRule::compileError($value);

        if ($error === null) {
            return;
        }

        $fail(":attribute is not a valid regular expression ({$error}).");
    }
}
