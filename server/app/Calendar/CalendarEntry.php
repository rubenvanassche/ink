<?php

namespace App\Calendar;

use App\Frame\Data\Enums\CalendarColor;
use Carbon\CarbonImmutable;

/*
 * Anything the calendar grid shows on one or more days: an event of a calendar, a public
 * holiday, or an icon. The days are local dates; `lastDay` is the last day it touches.
 * `startsAt` is null for an all day entry. `order` is the position of its legend entry in
 * config.yaml, which breaks ties within a day. `calendar` is the entity id it came from.
 */
class CalendarEntry
{
    public function __construct(
        public string $title,
        public CarbonImmutable $firstDay,
        public CarbonImmutable $lastDay,
        public ?CarbonImmutable $startsAt = null,
        public ?CalendarColor $color = null,
        public bool $holiday = false,
        public ?string $icon = null,
        public int $order = 0,
        public ?string $calendar = null,
    ) {}

    public function isAllDay(): bool
    {
        return $this->startsAt === null;
    }

    public function isBar(): bool
    {
        if (! $this->isAllDay() || $this->holiday || $this->icon !== null) {
            return false;
        }

        return $this->lastDay->greaterThan($this->firstDay);
    }

    public function touches(CarbonImmutable $day): bool
    {
        return $day->betweenIncluded($this->firstDay, $this->lastDay);
    }

    public function with(?string $title = null, ?string $icon = null, ?CarbonImmutable $lastDay = null): self
    {
        return new self(
            $title ?? $this->title,
            $this->firstDay,
            $lastDay ?? $this->lastDay,
            $this->startsAt,
            $this->color,
            $this->holiday,
            $icon ?? $this->icon,
            $this->order,
            $this->calendar,
        );
    }

    /*
     * Entries with the same key are the same event for deduplication and joining: the title
     * after the event rules, trimmed and without regard to case.
     */
    public function key(): string
    {
        return mb_strtolower(trim($this->title));
    }

    public function days(): int
    {
        return (int) round($this->firstDay->diffInDays($this->lastDay)) + 1;
    }
}
