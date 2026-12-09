<?php

namespace App\Calendar;

use Carbon\CarbonImmutable;

/*
 * The refresh state of one calendar from config.yaml, for the preview pages.
 */
class CalendarStatus
{
    public function __construct(
        public string $entity,
        public string $label,
        public string $colour,
        public int $events = 0,
        public ?CarbonImmutable $refreshedAt = null,
        public ?CarbonImmutable $refreshedFrom = null,
        public ?CarbonImmutable $refreshedUntil = null,
        public ?CarbonImmutable $failedAt = null,
        public ?string $error = null,
    ) {}

    public function isFailing(): bool
    {
        if ($this->failedAt === null) {
            return false;
        }

        return $this->refreshedAt === null || $this->failedAt->greaterThan($this->refreshedAt);
    }
}
