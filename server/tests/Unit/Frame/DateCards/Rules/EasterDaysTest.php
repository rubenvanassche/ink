<?php

use App\Frame\DateCards\Rules\EasterDays;

it('finds Easter Sunday', function (int $year, string $sunday) {
    expect(EasterDays::sunday($year)->format('Y-m-d'))->toBe($sunday);
})->with([
    [2024, '2024-03-31'],
    [2025, '2025-04-20'],
    [2026, '2026-04-05'],
    [2027, '2027-03-28'],
    [2028, '2028-04-16'],
    [2029, '2029-04-01'],
    [2030, '2030-04-21'],
    [2031, '2031-04-13'],
    [2032, '2032-03-28'],
    [2033, '2033-04-17'],
    [2034, '2034-04-09'],
    [2035, '2035-03-25'],
    [2038, '2038-04-25'],
    [2285, '2285-03-22'],
]);

it('counts days from Easter in local days, also across the clock change', function () {
    $easter = new EasterDays(-2, 1, 'Easter');

    expect($easter->fallsOn(brussels('2027-03-25'), null))->toBeFalse()
        ->and($easter->fallsOn(brussels('2027-03-26'), null))->toBeTrue()
        ->and($easter->fallsOn(brussels('2027-03-29'), null))->toBeTrue()
        ->and($easter->fallsOn(brussels('2027-03-30'), null))->toBeFalse();
});
