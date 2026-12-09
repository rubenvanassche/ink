<?php

namespace App\Weather;

use App\Weather\Enums\WarningLevel;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/* A warning of the KMI, with the period it holds for and its type in Dutch ("wind"). */
class WeatherWarning extends Data
{
    public function __construct(
        public WarningLevel $level,
        public string $type,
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
