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

    config(['frame.date_cards.forced' => [['card' => 'pi-dag', 'date' => '2027-03-09']]]);

    $evening = app(KeepDateCardAction::class)->execute(brussels('2027-03-09 22:55'), $dry);

    expect($morning->decoration)->toBe('regendag')
        ->and($evening)->toEqual($morning)
        ->and(DateCard::query()->count())->toBe(1)
        ->and(DateCard::forDay(brussels('2027-03-09'))->rule)->toBe('regendag')
        ->and(DateCard::forDay(brussels('2027-03-09'))->weather->toArray())->toBe($rain->toArray());
});

it('chooses again on the next local day', function () {
    app(KeepDateCardAction::class)->execute(brussels('2027-03-13 23:00'));

    $next = app(KeepDateCardAction::class)->execute(brussels('2027-03-14 00:30')->utc());

    expect($next->decoration)->toBe('pi-dag')
        ->and(DateCard::query()->orderBy('date')->pluck('rule')->all())->toBe(['gewone-dag', 'pi-dag']);
});
