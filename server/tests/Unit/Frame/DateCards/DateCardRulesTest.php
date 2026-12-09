<?php

use App\Frame\Data\DayWeatherData;
use App\Frame\DateCards\DateCardRule;
use App\Frame\DateCards\DateCardRuleKind;
use App\Frame\DateCards\DateCardRules;
use App\Frame\DateCards\Decoration;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config([
        'frame.birthdays' => [
            ['name' => 'Ouder', 'date' => '1985-06-12', 'family' => true],
            ['name' => 'Kind', 'date' => '2016-02-29', 'family' => true],
        ],
        'frame.wedding_day' => '2012-09-11',
    ]);
});

it('gives every card exactly one rule', function () {
    $rules = collect(app(DateCardRules::class)->occasions());

    expect($rules->map(fn (DateCardRule $rule) => $rule->decoration)->sortBy->value->values()->all())
        ->toBe(collect(Decoration::cases())->sortBy->value->values()->all());
});

it('gives every rule its own priority, so two rules never tie', function () {
    $priorities = collect(app(DateCardRules::class)->occasions())->map->priority;

    expect($priorities->unique())->toHaveCount($priorities->count())
        ->and($priorities->min())->toBeGreaterThan(0);
});

it('orders the kinds as documented: family, one day cards, the Christmas steps, weather', function () {
    $rules = collect(app(DateCardRules::class)->occasions());

    $priorities = fn (DateCardRuleKind $kind) => $rules->filter(fn (DateCardRule $rule) => $rule->kind === $kind)->map->priority;

    expect($rules->firstWhere('decoration', Decoration::Birthday)->priority)->toBe($rules->max->priority)
        ->and($priorities(DateCardRuleKind::Personal)->min())->toBeGreaterThan($priorities(DateCardRuleKind::Day)->max())
        ->and($priorities(DateCardRuleKind::Day)->min())->toBeGreaterThan($priorities(DateCardRuleKind::Period)->max())
        ->and($priorities(DateCardRuleKind::Period)->min())->toBeGreaterThan($priorities(DateCardRuleKind::Weather)->max());
});

it('lets only the Christmas steps last several days, with New Year as two single days', function () {
    $periods = collect(app(DateCardRules::class)->occasions())
        ->filter(fn (DateCardRule $rule) => $rule->kind === DateCardRuleKind::Period)
        ->map(fn (DateCardRule $rule) => $rule->decoration->value)
        ->values()
        ->all();

    expect($periods)->each->toStartWith('kerst-stap-')
        ->and($periods)->toHaveCount(7)
        ->and(ruleFor(Decoration::NewYear)->occasion->description())->toBe('31 December, or 1 January');
});

function ruleFor(Decoration $decoration): DateCardRule
{
    return collect(app(DateCardRules::class)->occasions())->first(fn (DateCardRule $rule) => $rule->decoration === $decoration);
}

it('only produces dates the drawing of the card was made for', function (Decoration $decoration) {
    $rule = ruleFor($decoration);
    $weathers = [null, ...weatherCardForecasts()];

    $day = CarbonImmutable::create(2024, 1, 1, 0, 0, 0, 'Europe/Brussels');
    $produced = 0;

    while ($day->year <= 2040) {
        foreach ($weathers as $weather) {
            if (! $rule->appliesOn($day, $weather)) {
                continue;
            }

            $produced++;

            expect($rule->decoration->fits($day))->toBeTrue("{$rule->name()} falls on {$day->format('Y-m-d')}, which its drawing was not made for");
        }

        $day = $day->addDay();
    }

    expect($produced)->toBeGreaterThan(0);
})->with(Decoration::cases());

it('leaves out the cards that are off, and puts forced cards on top', function () {
    config([
        'frame.date_cards.off' => ['halloween', 'vrijdag-de-13e'],
        'frame.date_cards.forced' => [['card' => 'halloween', 'date' => '2027-10-29']],
    ]);

    $rules = collect(app(DateCardRules::class)->all());

    expect($rules->first()->name())->toBe('halloween (forced)')
        ->and($rules->first()->priority)->toBe(1000)
        ->and($rules->map->name())->not->toContain('halloween')
        ->and($rules->map->name())->not->toContain('vrijdag-de-13e')
        ->and($rules->map->priority->all())->toBe($rules->map->priority->sortDesc()->values()->all());
});

it('describes every rule for the year page', function (Decoration $decoration) {
    expect(ruleFor($decoration)->occasion->description())->toBeString()->not->toBe('');
})->with(Decoration::cases());

it('reads the weather thresholds from config', function () {
    config(['frame.date_cards.weather.hot_above_degrees' => 30]);

    $hot = collect(app(DateCardRules::class)->occasions())->first(fn (DateCardRule $rule) => $rule->decoration === Decoration::HotDay);
    $july = CarbonImmutable::create(2027, 7, 10, 0, 0, 0, 'Europe/Brussels');

    expect($hot->appliesOn($july, new DayWeatherData(29, 0, 0, 2)))->toBeFalse()
        ->and($hot->appliesOn($july, new DayWeatherData(31, 0, 0, 2)))->toBeTrue();
});

/**
 * A forecast just over the threshold of each weather card in config.yaml.
 *
 * @return array<int, DayWeatherData>
 */
function weatherCardForecasts(): array
{
    $thresholds = config('frame.date_cards.weather');

    return [
        new DayWeatherData(maxTemperature: $thresholds['frost_below_degrees'] - 2, precipitationMm: 2, snowfallCm: 3, windBeaufort: 3),
        new DayWeatherData(maxTemperature: 12, precipitationMm: $thresholds['light_rain_mm'], snowfallCm: 0, windBeaufort: 3),
        new DayWeatherData(maxTemperature: 12, precipitationMm: $thresholds['rain_mm'], snowfallCm: 0, windBeaufort: 3),
        new DayWeatherData(maxTemperature: 12, precipitationMm: $thresholds['heavy_rain_mm'], snowfallCm: 0, windBeaufort: 3),
        new DayWeatherData(maxTemperature: 12, precipitationMm: 0, snowfallCm: 0, windBeaufort: $thresholds['autumn_wind_beaufort']),
        new DayWeatherData(maxTemperature: $thresholds['hot_above_degrees'] + 3, precipitationMm: 0, snowfallCm: 0, windBeaufort: 2),
    ];
}
