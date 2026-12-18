<?php

use App\Astronomy\Sun;

/*
 * Reference values for the centre of Brussels from timeanddate.com, which rounds to the minute.
 * Our time may differ by one minute from the rounded value.
 */
it('gives sunrise, sunset and the day length of Brussels within a minute', function (string $day, string $rise, string $set, string $length) {
    $times = (new Sun(50.8467, 4.3525))->times(brussels($day));

    [$hours, $minutes, $seconds] = array_map(intval(...), explode(':', $length));

    expect(abs($times->rise->diffInSeconds(brussels("{$day} {$rise}"))))->toBeLessThanOrEqual(90)
        ->and(abs($times->set->diffInSeconds(brussels("{$day} {$set}"))))->toBeLessThanOrEqual(90)
        ->and(abs($times->dayLength() - ($hours * 3600 + $minutes * 60 + $seconds)))->toBeLessThanOrEqual(60)
        ->and($times->rise->timezone->getName())->toBe('Europe/Brussels');
})->with([
    'the shortest day' => ['2026-12-21', '08:42', '16:38', '7:56:18'],
    'the day after it' => ['2026-12-22', '08:42', '16:39', '7:56:19'],
    'a winter day' => ['2027-01-14', '08:39', '17:03', '8:24:10'],
    'the March equinox' => ['2027-03-20', '06:46', '18:55', '12:08:59'],
    'the day before summer time' => ['2027-03-27', '06:30', '19:06', '12:36:07'],
    'the first day of summer time' => ['2027-03-28', '07:28', '20:08', '12:39:59'],
    'the day before the longest day' => ['2027-06-20', '05:28', '21:59', '16:31:02'],
    'the longest day' => ['2027-06-21', '05:28', '21:59', '16:31:05'],
    'the September equinox' => ['2027-09-23', '07:29', '19:39', '12:09:26'],
    'the first day of winter time' => ['2027-10-31', '07:32', '17:19', '9:47:28'],
]);

it('knows whether the sun is up', function () {
    $times = (new Sun(50.8467, 4.3525))->times(brussels('2026-12-21'));

    expect($times->isUp(brussels('2026-12-21 08:30')))->toBeFalse()
        ->and($times->isUp(brussels('2026-12-21 12:00')))->toBeTrue()
        ->and($times->isUp(brussels('2026-12-21 16:45')))->toBeFalse();
});

it('has no sunrise in the polar night', function () {
    $times = (new Sun(78.22, 15.65))->times(brussels('2026-12-21'));

    expect($times->rise)->toBeNull()
        ->and($times->set)->toBeNull()
        ->and($times->dayLength())->toBeNull();
});

it('reads the location from the configuration', function () {
    config(['frame.location' => ['latitude' => 50.6326, 'longitude' => 5.5797]]);

    expect(app(Sun::class)->times(brussels('2026-12-21'))->rise)->toEqual((new Sun(50.6326, 5.5797))->times(brussels('2026-12-21'))->rise)
        ->and(app(Sun::class)->times(brussels('2026-12-21'))->rise->format('H:i'))->toBe('08:36');
});
