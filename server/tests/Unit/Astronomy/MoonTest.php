<?php

use App\Astronomy\Moon;
use App\Astronomy\MoonPhase;

/*
 * Every main phase of 2027 in Brussels time, from timeanddate.com (rounded to the minute).
 */
it('gives the moments of the main phases within two minutes', function () {
    $reference = [
        'new-moon' => ['2027-01-07 21:24', '2027-02-06 16:56', '2027-03-08 10:29', '2027-04-07 01:51', '2027-05-06 12:58', '2027-06-04 21:40', '2027-07-04 05:02', '2027-08-02 12:05', '2027-08-31 19:41', '2027-09-30 04:36', '2027-10-29 15:36', '2027-11-28 04:24', '2027-12-27 21:12'],
        'first-quarter' => ['2027-01-15 21:34', '2027-02-14 08:58', '2027-03-15 17:25', '2027-04-14 00:56', '2027-05-13 06:43', '2027-06-11 12:56', '2027-07-10 20:39', '2027-08-09 06:54', '2027-09-07 20:31', '2027-10-07 13:47', '2027-11-06 08:59', '2027-12-06 06:22'],
        'full-moon' => ['2026-12-24 02:28', '2027-01-22 13:17', '2027-02-21 00:23', '2027-03-22 11:43', '2027-04-21 00:27', '2027-05-20 12:59', '2027-06-19 02:44', '2027-07-18 17:44', '2027-08-17 09:28', '2027-09-16 01:03', '2027-10-15 15:47', '2027-11-14 04:25', '2027-12-13 17:08'],
        'last-quarter' => ['2027-01-29 11:55', '2027-02-28 06:16', '2027-03-30 02:53', '2027-04-28 22:17', '2027-05-28 15:57', '2027-06-27 06:54', '2027-07-26 18:54', '2027-08-25 04:27', '2027-09-23 12:20', '2027-10-22 19:29', '2027-11-21 01:48', '2027-12-20 10:10'],
    ];

    foreach ($reference as $phase => $moments) {
        foreach ($moments as $moment) {
            $expected = brussels($moment);
            $calculated = app(Moon::class)->next(MoonPhase::from($phase), $expected->subDays(3));

            expect(abs($calculated->diffInSeconds($expected)))->toBeLessThanOrEqual(120, "{$phase} of {$moment}, calculated {$calculated}");
        }
    }
});

it('names the phase of a local day', function (string $day, MoonPhase $phase) {
    expect(app(Moon::class)->phaseOn(brussels($day)))->toBe($phase);
})->with([
    'the day of full moon' => ['2026-12-24', MoonPhase::FullMoon],
    'the day after full moon' => ['2026-12-25', MoonPhase::Waning],
    'the day of last quarter' => ['2026-12-30', MoonPhase::LastQuarter],
    'the day of new moon, at 01:51' => ['2026-12-09', MoonPhase::NewMoon],
    'the day before new moon' => ['2026-12-08', MoonPhase::Waning],
    'between new moon and first quarter' => ['2026-12-12', MoonPhase::Waxing],
    'the day of first quarter' => ['2026-12-17', MoonPhase::FirstQuarter],
    'between first quarter and full moon' => ['2026-12-20', MoonPhase::Waxing],
    'new moon in summer time' => ['2027-07-04', MoonPhase::NewMoon],
]);

it('names the phases in Dutch', function () {
    expect(array_map(fn (MoonPhase $phase) => $phase->label(), MoonPhase::cases()))
        ->toBe(['Nieuwe maan', 'Wassende maan', 'Eerste kwartier', 'Volle maan', 'Afnemende maan', 'Laatste kwartier']);
});
