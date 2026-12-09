<?php

namespace App\Weather;

use App\Weather\Enums\WarningLevel;
use App\Weather\Enums\WarningType;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/* A warning of the KMI, with the period it holds for. */
class WeatherWarning extends Data
{
    public function __construct(
        public WarningLevel $level,
        public WarningType $type,
        public CarbonImmutable $from,
        public ?CarbonImmutable $until = null,
    ) {}

    public function holdsBetween(CarbonImmutable $from, CarbonImmutable $until): bool
    {
        if ($this->from->greaterThanOrEqualTo($until)) {
            return false;
        }

        return $this->until === null || $this->until->greaterThan($from);
    }
}
