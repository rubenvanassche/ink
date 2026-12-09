<?php

namespace App\DataDisk\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * The `calendar` of an event rule names an entity id or a label from `calendars` in the same
 * file. An entity id starts with `calendar.`, which a label may not, so the two never clash.
 */
class KnownCalendar implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    protected array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $calendars = collect(is_array($this->data['calendars'] ?? null) ? $this->data['calendars'] : [])
            ->filter(fn (mixed $calendar) => is_array($calendar));

        $known = str_starts_with($value, 'calendar.')
            ? $calendars->flatMap(fn (array $calendar) => (array) ($calendar['entity'] ?? []))
            : $calendars->pluck('label');

        if ($known->contains($value)) {
            return;
        }

        $fail(':attribute names ":input", which is not an entity id or a label under calendars.');
    }
}
