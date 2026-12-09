<?php

use App\Device\SlotSchedule;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->schedule = app(SlotSchedule::class);
});

it('reads the start values from the config', function () {
    expect($this->schedule)->toEqual(new SlotSchedule('Europe/Brussels', 7, 23, 60));
});

it('has a slot every hour from 07:00 to 23:00', function () {
    $slots = $this->schedule->slotsOn(brussels('2026-12-04 12:00'));

    expect($slots)->toHaveCount(17)
        ->and($slots->first()->format('Y-m-d H:i'))->toBe('2026-12-04 07:00')
        ->and($slots->last()->format('Y-m-d H:i'))->toBe('2026-12-04 23:00');
});

it('takes the local day of a moment in another timezone', function () {
    $slots = $this->schedule->slotsOn(CarbonImmutable::parse('2026-12-04 23:30', 'UTC'));

    expect($slots->first()->format('Y-m-d H:i T'))->toBe('2026-12-05 07:00 CET');
});

it('finds the slot a moment belongs to', function (string $moment, string $slot) {
    expect($this->schedule->slotAt(brussels($moment))->format('Y-m-d H:i'))->toBe($slot);
})->with([
    'on the slot' => ['2026-12-04 07:00:00', '2026-12-04 07:00'],
    'during the day' => ['2026-12-04 15:59:59', '2026-12-04 15:00'],
    'after the last slot' => ['2026-12-04 23:30', '2026-12-04 23:00'],
    'after midnight' => ['2026-12-05 00:10', '2026-12-04 23:00'],
    'before the first slot' => ['2026-12-05 06:59:59', '2026-12-04 23:00'],
]);

it('finds the next slot after a moment', function (string $moment, string $slot) {
    expect($this->schedule->nextSlotAfter(brussels($moment))->format('Y-m-d H:i'))->toBe($slot);
})->with([
    'on a slot' => ['2026-12-04 15:00', '2026-12-04 16:00'],
    'just before a slot' => ['2026-12-04 15:59:59', '2026-12-04 16:00'],
    'on the last slot' => ['2026-12-04 23:00', '2026-12-05 07:00'],
    'before midnight' => ['2026-12-04 23:59', '2026-12-05 07:00'],
    'after midnight' => ['2026-12-05 00:01', '2026-12-05 07:00'],
    'at the turn of the year' => ['2026-12-31 23:30', '2027-01-01 07:00'],
]);

it('counts a request up to 5 minutes before a slot as that slot', function (string $moment, string $slot) {
    expect($this->schedule->slotForRequest(brussels($moment))->format('Y-m-d H:i'))->toBe($slot);
})->with([
    ['2026-12-04 14:54:59', '2026-12-04 14:00'],
    ['2026-12-04 14:55:00', '2026-12-04 15:00'],
    ['2026-12-04 15:20:00', '2026-12-04 15:00'],
    ['2026-12-05 06:56:00', '2026-12-05 07:00'],
]);

it('sleeps until the next slot', function (string $moment, int $seconds) {
    expect($this->schedule->sleepSeconds(brussels($moment)))->toBe($seconds);
})->with([
    'on a slot' => ['2026-12-04 15:00:00', 3600],
    'a little late' => ['2026-12-04 15:00:20', 3580],
    'in the middle of the hour' => ['2026-12-04 14:20:00', 40 * 60],
    'a little early for the next slot' => ['2026-12-04 14:58:00', 62 * 60],
    'on the last slot' => ['2026-12-04 23:00:00', 8 * 3600],
    'before midnight' => ['2026-12-04 23:59:00', 7 * 3600 + 60],
    'after midnight' => ['2026-12-05 00:30:00', 6 * 3600 + 30 * 60],
    'on the first slot' => ['2026-12-05 07:00:00', 3600],
]);

it('sleeps one hour less on the night summer time starts', function () {
    expect($this->schedule->sleepSeconds(brussels('2027-03-27 23:00')))->toBe(7 * 3600)
        ->and($this->schedule->sleepSeconds(brussels('2027-03-28 07:00')))->toBe(3600)
        ->and($this->schedule->nextSlotAfter(brussels('2027-03-27 23:00'))->format('Y-m-d H:i T'))->toBe('2027-03-28 07:00 CEST');
});

it('sleeps one hour more on the night summer time ends', function () {
    expect($this->schedule->sleepSeconds(brussels('2027-10-30 23:00')))->toBe(9 * 3600)
        ->and($this->schedule->sleepSeconds(brussels('2027-10-31 07:00')))->toBe(3600)
        ->and($this->schedule->nextSlotAfter(brussels('2027-10-30 23:00'))->format('Y-m-d H:i T'))->toBe('2027-10-31 07:00 CET');
});

it('keeps slots unique on the night summer time starts when the schedule runs all night', function () {
    $schedule = new SlotSchedule('Europe/Brussels', 0, 23, 60);

    $slots = $schedule->slotsOn(brussels('2027-03-28 12:00'))->map->format('H:i');

    expect($slots)->toHaveCount(23)
        ->and($slots->all())->not->toContain('02:00')
        ->and($schedule->sleepSeconds(brussels('2027-03-28 01:00')))->toBe(3600)
        ->and($schedule->slotsOn(brussels('2027-10-31 12:00')))->toHaveCount(24);
});

it('sleeps until the next slot after a button press', function (string $moment, int $seconds) {
    expect($this->schedule->sleepSeconds(brussels($moment), afterButtonPress: true))->toBe($seconds);
})->with([
    'with the next slot 20 minutes away' => ['2026-12-04 15:40:00', 20 * 60],
    'with the next slot exactly 15 minutes away' => ['2026-12-04 15:45:00', 15 * 60],
    'at night' => ['2026-12-05 02:00:00', 5 * 3600],
    'just after a slot' => ['2026-12-04 15:00:30', 3570],
]);

it('skips the next slot after a button press when it is less than 15 minutes away', function (string $moment, int $seconds) {
    expect($this->schedule->sleepSeconds(brussels($moment), afterButtonPress: true))->toBe($seconds);
})->with([
    'during the day' => ['2026-12-04 15:50:00', 70 * 60],
    'just before a slot' => ['2026-12-04 15:59:59', 3601],
    'before the last slot' => ['2026-12-04 22:50:00', 8 * 3600 + 10 * 60],
    'before the first slot' => ['2026-12-05 06:46:00', 74 * 60],
]);

it('never asks for more than 24 hours of sleep', function () {
    $schedule = new SlotSchedule('Europe/Brussels', 7, 7, 60);

    expect($schedule->sleepSeconds(brussels('2027-03-27 07:00')))->toBe(23 * 3600)
        ->and($schedule->sleepSeconds(brussels('2027-10-30 07:00')))->toBe(24 * 3600);
});

it('places slots at the interval', function () {
    $schedule = new SlotSchedule('Europe/Brussels', 7, 9, 45);

    expect($schedule->slotsOn(brussels('2026-12-04'))->map->format('H:i')->all())->toBe(['07:00', '07:45', '08:30'])
        ->and($schedule->sleepSeconds(brussels('2026-12-04 07:00')))->toBe(45 * 60);
});

it('knows the schedule\'s hours of a day', function () {
    $schedule = new SlotSchedule('Europe/Brussels', 7, 23, 60);

    expect($schedule->isWithinHours(brussels('2027-03-16 06:59')))->toBeFalse()
        ->and($schedule->isWithinHours(brussels('2027-03-16 07:00')))->toBeTrue()
        ->and($schedule->isWithinHours(brussels('2027-03-16 23:00')->utc()))->toBeTrue()
        ->and($schedule->isWithinHours(brussels('2027-03-16 23:01')))->toBeFalse();
});

it('counts only the minutes within the schedule\'s hours', function () {
    $schedule = new SlotSchedule('Europe/Brussels', 7, 23, 60);

    expect($schedule->minutesWithinHoursBetween(brussels('2027-03-16 10:00'), brussels('2027-03-16 13:00')))->toBe(180)
        ->and($schedule->minutesWithinHoursBetween(brussels('2027-03-16 22:00'), brussels('2027-03-17 08:30')))->toBe(150)
        ->and($schedule->minutesWithinHoursBetween(brussels('2027-03-16 23:30'), brussels('2027-03-17 06:00')))->toBe(0)
        ->and($schedule->minutesWithinHoursBetween(brussels('2027-03-16 10:00'), brussels('2027-03-18 10:00')))->toBe(2 * 16 * 60)
        ->and($schedule->minutesWithinHoursBetween(brussels('2027-03-27 22:00'), brussels('2027-03-28 08:00')->utc()))->toBe(120);
});
