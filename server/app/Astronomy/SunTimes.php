<?php

namespace App\Astronomy;

use Carbon\CarbonImmutable;

class SunTimes
{
    public function __construct(
        public ?CarbonImmutable $rise,
        public ?CarbonImmutable $set,
    ) {}

    /* The time between sunrise and sunset, in seconds. */
    public function dayLength(): ?int
    {
        if ($this->rise === null || $this->set === null) {
            return null;
        }

        return $this->set->getTimestamp() - $this->rise->getTimestamp();
    }

    public function isUp(CarbonImmutable $moment): bool
    {
        if ($this->rise === null || $this->set === null) {
            return false;
        }

        return $moment->greaterThanOrEqualTo($this->rise) && $moment->lessThan($this->set);
    }
}
