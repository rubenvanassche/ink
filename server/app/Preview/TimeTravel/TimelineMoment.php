<?php

namespace App\Preview\TimeTravel;

use Carbon\CarbonImmutable;

/*
 * A moment the time travel page can step to: a slot of the schedule, or the start of a stored
 * device frame that is not a slot (a button press). `$replayed` is the device frame the page
 * replays for it, null when the page builds the frame.
 */
class TimelineMoment
{
    /** @param array<int, string> $changes what differs from the picture of the moment before, empty when nothing does */
    public function __construct(
        public CarbonImmutable $at,
        public bool $isSlot,
        public ?string $replayed,
        public bool $startsFrame = false,
        public array $changes = [],
    ) {}

    public function isButtonPress(): bool
    {
        return ! $this->isSlot;
    }

    public function isChange(): bool
    {
        return $this->changes !== [];
    }

    /*
     * The changes in a few words, for a button: "band, photo".
     */
    public function summary(): string
    {
        return collect($this->changes)
            ->map(fn (string $change) => match (true) {
                str_starts_with($change, 'band') => 'band',
                str_starts_with($change, 'built') => 'built',
                default => $change,
            })
            ->unique()
            ->take(2)
            ->implode(', ');
    }

    /** @return array{date: string, time: string} */
    public function query(): array
    {
        return self::queryFor($this->at);
    }

    /** @return array{date: string, time: string} */
    public static function queryFor(CarbonImmutable $moment): array
    {
        return [
            'date' => $moment->format('Y-m-d'),
            'time' => $moment->second === 0 ? $moment->format('H:i') : $moment->format('H:i:s'),
        ];
    }
}
