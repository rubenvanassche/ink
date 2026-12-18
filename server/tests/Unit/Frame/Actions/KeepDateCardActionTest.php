<?php

use App\Frame\Actions\KeepDateCardAction;
use App\Frame\Data\DayWeatherData;
use App\Models\DateCard;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('stores the card of the first render and keeps it for the rest of the day', function () {
    $rain = new DayWeatherData(maxTemperature: 9, precipitationMm: 12, snowfallCm: 0, windBeaufort: 4);
    $dry = new DayWeatherData(maxTemperature: 9, precipitationMm: 0, snowfallCm: 0, windBeaufort: 4);

    $morning = app(KeepDateCardAction::class)->execute(brussels('2027-03-09 06:55')->utc(), $rain);

    config(['frame.date_cards.off' => ['regendag']]);

    $evening = app(KeepDateCardAction::class)->execute(brussels('2027-03-09 22:55'), $dry);

    expect($morning->decoration)->toBe('regendag')
        ->and($evening)->toEqual($morning)
        ->and(DateCard::query()->sole()->only(['date', 'decoration']))->toBe(['date' => '2027-03-09', 'decoration' => 'regendag']);
});

it('chooses again on the next local day', function () {
    app(KeepDateCardAction::class)->execute(brussels('2027-03-13 23:00'));

    $next = app(KeepDateCardAction::class)->execute(brussels('2027-03-14 00:30')->utc());

    expect($next->decoration)->toBe('pi-dag')
        ->and(DateCard::query()->orderBy('date')->pluck('decoration')->all())->toBe([null, 'pi-dag']);
});

it('chooses again when the stored card no longer exists', function () {
    DateCard::query()->create(['date' => '2027-03-14', 'decoration' => 'verdwenen-kaart']);

    expect(app(KeepDateCardAction::class)->execute(brussels('2027-03-14 08:00'))->decoration)->toBe('pi-dag')
        ->and(DateCard::forDay(brussels('2027-03-14'))->decoration)->toBe('pi-dag');
});
