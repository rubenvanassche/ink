<?php

namespace App\DataDisk\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * `garbage.names`: a map from a waste type as Home Assistant names it to the name the frame
 * shows, such as `Papier: Papier en karton`.
 */
class GarbageNames implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        if ($value !== [] && array_is_list($value)) {
            $fail("{$attribute} must be a map from a waste type of Home Assistant to the name the frame shows, such as `Papier: Papier en karton`.");

            return;
        }

        foreach ($value as $type => $name) {
            if (! is_string($name) || trim($name) === '') {
                $fail("{$attribute}: the name for {$type} must be text.");

                continue;
            }

            if (mb_strlen($name) > 40) {
                $fail("{$attribute}: the name for {$type} must be at most 40 characters.");
            }
        }
    }
}
