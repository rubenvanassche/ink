<?php

namespace App\DataDisk\Rules;

use App\Frame\DateCards\Decoration;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * `date_cards.moved` and `date_cards.forced`: a drawing is made for the day numbers and months
 * it can fall on, so it keeps clear of their text. A card on another date could cover the day
 * number, so that is an error. The checks of single items (a known card, a real date) come
 * from the item rules; this rule only looks at items that passed those.
 */
class FittingDateCards implements ValidationRule
{
    public function __construct(protected bool $moved) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $seen = [];

        foreach ($value as $index => $item) {
            $position = $index + 1;

            $decoration = is_array($item) && is_string($item['card'] ?? null) ? Decoration::tryFrom($item['card']) : null;

            $date = $this->date(is_array($item) ? ($item['date'] ?? null) : null);

            if ($decoration === null || $date === null) {
                continue;
            }

            if (! $decoration->fits($date)) {
                $fail("Item {$position} of {$attribute}: the drawing of {$decoration->value} is made for {$this->fitsOn($decoration)} only, so it would cover the text on {$date->format('j F Y')}.");

                continue;
            }

            $key = $this->moved ? "{$decoration->value} in {$date->year}" : $date->format('Y-m-d');

            if (isset($seen[$key])) {
                $fail($this->moved
                    ? "Item {$position} of {$attribute} moves {$key} a second time."
                    : "Item {$position} of {$attribute} forces a second card on {$key}.");

                continue;
            }

            $seen[$key] = true;
        }
    }

    protected function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map(intval(...), explode('-', $value));

        return checkdate($month, $day, $year) ? CarbonImmutable::create($year, $month, $day) : null;
    }

    protected function fitsOn(Decoration $decoration): string
    {
        $drawing = $decoration->drawing();

        $days = $drawing->days();

        $range = $days === range(min($days), max($days)) && count($days) > 1
            ? min($days).' to '.max($days)
            : implode(', ', $days);

        return count($days) === 31
            ? implode(' or ', $drawing->months())
            : "days {$range} of ".implode(' or ', $drawing->months());
    }
}
