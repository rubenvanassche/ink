<?php

namespace App\DataDisk\Rules;

use App\Frame\DateCards\Decoration;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class KnownDateCard implements ValidationRule
{
    /** @param array<int, Decoration>|null $only the cards this key accepts, every card when null */
    public function __construct(protected ?array $only = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $known = $this->only ?? Decoration::cases();

        if (is_string($value) && in_array(Decoration::tryFrom($value), $known, true)) {
            return;
        }

        $fail(self::message(':attribute', $value, $known));
    }

    /** @param array<int, Decoration>|null $known */
    public static function message(string $subject, mixed $value, ?array $known = null): string
    {
        $names = collect($known ?? Decoration::cases())->map(fn (Decoration $decoration) => $decoration->value);

        $text = is_scalar($value) ? (string) $value : json_encode($value);

        $suggestion = $names
            ->sortBy(fn (string $name) => levenshtein($text, $name))
            ->first(fn (string $name) => levenshtein($text, $name) <= 3);

        $message = "{$subject} is not a date card that can be used here: \"{$text}\". Known: {$names->implode(', ')}.";

        return $suggestion === null ? $message : "{$message} Did you mean {$suggestion}?";
    }
}
