<?php

namespace App\Frame\DateCards;

use App\Frame\Data\DateCardData;
use Carbon\CarbonImmutable;

/* The card of one day: the rule that won, or none for an ordinary day, and every rule that applied. */
class DateCardChoice
{
    /** @param array<int, DateCardRule> $candidates every rule that applied, highest priority first */
    public function __construct(
        public CarbonImmutable $day,
        public array $candidates,
    ) {}

    public function winner(): ?DateCardRule
    {
        return $this->candidates[0] ?? null;
    }

    public function decoration(): ?Decoration
    {
        return $this->winner()?->decoration;
    }

    public function ruleName(): string
    {
        return $this->winner()?->name() ?? 'gewone-dag';
    }

    public function priority(): int
    {
        return $this->winner()?->priority ?? 0;
    }

    public function card(): DateCardData
    {
        return DateCardData::forDay($this->day, $this->decoration());
    }
}
