<?php

namespace App\Device;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class SlotSchedule
{
    public function __construct(
        public string $timezone,
        public int $firstHour,
        public int $lastHour,
        public int $intervalMinutes,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('frame.schedule.timezone'),
            config('frame.schedule.first_hour'),
            config('frame.schedule.last_hour'),
            config('frame.schedule.interval_minutes'),
        );
    }

    /**
     * Slots are wall clock times, so a slot stays at 07:00 when the clocks change. A wall
     * clock time that does not exist on the day summer time starts moves forward and can
     * then fall on another slot, so slots are unique by their moment.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function slotsOn(CarbonInterface $day): Collection
    {
        $date = CarbonImmutable::parse(CarbonImmutable::instance($day)->setTimezone($this->timezone)->toDateString(), $this->timezone);

        return collect(range($this->firstHour * 60, $this->lastHour * 60, $this->intervalMinutes))
            ->map(fn (int $minutes) => $date->setTime(intdiv($minutes, 60), $minutes % 60))
            ->unique(fn (CarbonImmutable $slot) => $slot->getTimestamp())
            ->sortBy(fn (CarbonImmutable $slot) => $slot->getTimestamp())
            ->values();
    }

    public function slotAt(CarbonInterface $moment): CarbonImmutable
    {
        $local = CarbonImmutable::instance($moment)->setTimezone($this->timezone);

        return $this->slotsOn($local)->last(fn (CarbonImmutable $slot) => $slot->lessThanOrEqualTo($local))
            ?? $this->slotsOn($local->subDay())->last();
    }

    public function nextSlotAfter(CarbonInterface $moment): CarbonImmutable
    {
        $local = CarbonImmutable::instance($moment)->setTimezone($this->timezone);

        return $this->slotsOn($local)->first(fn (CarbonImmutable $slot) => $slot->greaterThan($local))
            ?? $this->slotsOn($local->addDay())->first();
    }

    /*
     * The sleep timer of the device runs a little fast or slow. A device that wakes up to
     * 5 minutes before a slot belongs to that slot, so it gets the new frame and does not
     * wake again a few minutes later.
     */
    public function slotForRequest(CarbonInterface $moment): CarbonImmutable
    {
        return $this->slotAt(CarbonImmutable::instance($moment)->addMinutes(5));
    }

    /*
     * After a button press the panel shows a fresh frame. A slot less than 15 minutes later
     * is skipped, so the panel does not repaint twice in a row.
     */
    public function sleepSeconds(CarbonInterface $moment, bool $afterButtonPress = false): int
    {
        $moment = CarbonImmutable::instance($moment);

        $wake = $afterButtonPress
            ? $this->nextSlotAfter($moment)
            : $this->nextSlotAfter($this->slotForRequest($moment));

        if ($afterButtonPress && $moment->diffInSeconds($wake) < 15 * 60) {
            $wake = $this->nextSlotAfter($wake);
        }

        return (int) max(60, min(24 * 60 * 60, $moment->diffInSeconds($wake)));
    }

    /*
     * The schedule's hours of a day run from the first slot to the last one, 07:00 to 23:00 by
     * default. The device sleeps outside them, and no notification goes out then.
     */
    public function isWithinHours(CarbonInterface $moment): bool
    {
        $local = CarbonImmutable::instance($moment)->setTimezone($this->timezone);

        [$start, $end] = $this->hoursOn($local);

        return $local->betweenIncluded($start, $end);
    }

    /*
     * How many minutes from `$from` to `$until` fall within the schedule's hours, so a night
     * the device sleeps through does not count as silence.
     */
    public function minutesWithinHoursBetween(CarbonInterface $from, CarbonInterface $until): int
    {
        $from = CarbonImmutable::instance($from)->setTimezone($this->timezone);
        $until = CarbonImmutable::instance($until)->setTimezone($this->timezone);

        $minutes = 0;

        for ($day = $from->startOfDay(); $day->lessThanOrEqualTo($until); $day = $day->addDay()) {
            [$start, $end] = $this->hoursOn($day);

            $overlapStart = $start->max($from);
            $overlapEnd = $end->min($until);

            if ($overlapEnd->greaterThan($overlapStart)) {
                $minutes += (int) $overlapStart->diffInMinutes($overlapEnd);
            }
        }

        return $minutes;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    protected function hoursOn(CarbonImmutable $day): array
    {
        $date = CarbonImmutable::parse($day->toDateString(), $this->timezone);

        return [$date->setTime($this->firstHour, 0), $date->setTime($this->lastHour, 0)];
    }
}
