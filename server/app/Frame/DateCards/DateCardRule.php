<?php

namespace App\Frame\DateCards;

use App\Frame\Data\DayWeatherData;
use App\Frame\DateCards\Rules\Occasion;
use Carbon\CarbonImmutable;

class DateCardRule
{
    public function __construct(
        public Decoration $decoration,
        public int $priority,
        public DateCardRuleKind $kind,
        public Occasion $occasion,
    ) {}

    public function appliesOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        return $this->occasion->fallsOn($day, $weather);
    }

    /* The name the year page, the stored card and conflicts.md use. */
    public function name(): string
    {
        return $this->kind === DateCardRuleKind::Forced
            ? "{$this->decoration->value} (forced)"
            : $this->decoration->value;
    }
}
