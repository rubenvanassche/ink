<?php

use App\Frame\Actions\GatherWidgetCandidatesAction;
use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Data\Enums\WidgetAccent;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Icons\WeatherCondition;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\Text;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetOutcome;
use App\Garbage\GarbageCollection;
use App\Garbage\GarbageSchedule;
use App\Groceries\GroceryList;
use App\Weather\CurrentWeather;
use App\Weather\DayForecast;
use App\Weather\Enums\WarningLevel;
use App\Weather\HourForecast;
use App\Weather\PollenReading;
use App\Weather\RainForecast;
use App\Weather\RainStep;
use App\Weather\WeatherReport;
use App\Weather\WeatherWarning;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @return array<string, WidgetCandidateData> */
function candidates(string $moment, ?WeatherReport $weather = null, ?int $batteryMv = null, ?GroceryList $groceries = null, ?GarbageSchedule $garbage = null): array
{
    return collect(app(GatherWidgetCandidatesAction::class)->execute(new WidgetContext(brussels($moment), $weather, $batteryMv, $groceries, $garbage)))
        ->keyBy(fn (WidgetCandidateData $candidate) => $candidate->kind->value)
        ->all();
}

/** @param array<string, mixed> $values */
function weatherAt(string $moment, array $values = []): WeatherReport
{
    $moment = brussels($moment);

    return new WeatherReport(...[
        'fetchedAt' => $moment,
        'current' => new CurrentWeather(8, WeatherCondition::PartlyCloudy, 10, null, 270, 0),
        'days' => [
            new DayForecast($moment->format('Y-m-d'), WeatherCondition::Cloudy, 10, 3, 0, windSpeed: 10),
            new DayForecast($moment->addDay()->format('Y-m-d'), WeatherCondition::Sunny, 12, 4, 0, windSpeed: 10),
        ],
        'hours' => hourly($moment, []),
        ...$values,
    ]);
}

/**
 * @param  array<string, mixed>  $values  the same values for every hour
 * @return array<int, HourForecast>
 */
function hourly(CarbonImmutable $from, array $values): array
{
    return collect(range(0, 23))
        ->map(fn (int $hour) => new HourForecast(...['time' => $from->startOfHour()->addHours($hour), 'condition' => WeatherCondition::Cloudy, 'temperature' => 8, 'windSpeed' => 10, ...$values]))
        ->all();
}

/** @param array<int, float> $intensities */
function radar(string $from, array $intensities, int $steps = 15): RainForecast
{
    return new RainForecast(10, collect(range(0, $steps - 1))
        ->map(fn (int $step) => new RainStep(brussels($from)->addMinutes(10 * $step), $intensities[$step] ?? 0))
        ->all());
}

describe('Weer', function () {
    it('shows the temperature now and the range of today', function () {
        $weer = candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00'))['weer'];

        expect($weer->widget->value)->toBe('8°')
            ->and($weer->widget->sub)->toBe('min. 3° · max. 10°')
            ->and($weer->widget->icon)->toBe('weather-partly-cloudy')
            ->and($weer->widget->layout)->toBe(WidgetLayout::Value);
    });

    it('widens the range of today with the temperature now and writes frost with a minus sign', function () {
        $weer = candidates('2027-01-14 07:00', weatherAt('2027-01-14 07:00', ['current' => new CurrentWeather(-2.4, WeatherCondition::Snow)]))['weer'];

        expect($weer->widget->value)->toBe('−2°')
            ->and($weer->widget->sub)->toBe('min. −2° · max. 10°')
            ->and($weer->widget->icon)->toBe('weather-snow');
    });

    it('shows the night variant of the weather while the sun is down', function () {
        expect(candidates('2027-03-16 22:00', weatherAt('2027-03-16 22:00'))['weer']->widget->icon)->toBe('weather-partly-cloudy-night');
    });

    it('shows dashes without weather, and the other weather widgets disappear', function () {
        $candidates = candidates('2027-03-16 18:00');

        expect($candidates['weer']->widget->value)->toBe('–')
            ->and($candidates['weer']->widget->sub)->toBe('min. – · max. –')
            ->and($candidates['weer']->widget->icon)->toBe('weather-cloudy')
            ->and(array_keys($candidates))->toBe(['weer', 'zon', 'maan', 'daglicht']);
    });
});

describe('Waarschuwing', function () {
    it('shows the most severe warning of the next 24 hours, above everything else', function (WarningLevel $level, int $score, string $value, WidgetAccent $accent) {
        $warning = candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['warnings' => [
            new WeatherWarning(WarningLevel::Yellow, 'regen', brussels('2027-03-16 12:00'), brussels('2027-03-16 20:00')),
            new WeatherWarning($level, 'wind', brussels('2027-03-16 18:00'), brussels('2027-03-17 04:00')),
        ]]))['waarschuwing'];

        expect($warning->score)->toBe($score)
            ->and($warning->widget->title)->toBe('Opgelet')
            ->and($warning->widget->value)->toBe($value)
            ->and($warning->widget->accent)->toBe($accent)
            ->and($warning->widget->icon)->toBe('warning');
    })->with([
        'code oranje' => [WarningLevel::Orange, 98, 'Code oranje', WidgetAccent::Orange],
        'code rood' => [WarningLevel::Red, 100, 'Code rood', WidgetAccent::Red],
    ]);

    it('says when the warning starts or ends', function (string $from, ?string $until, string $sub) {
        $warning = candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['warnings' => [
            new WeatherWarning(WarningLevel::Yellow, 'onweer', brussels($from), $until === null ? null : brussels($until)),
        ]]))['waarschuwing'];

        expect($warning->score)->toBe(95)
            ->and($warning->widget->sub)->toBe($sub);
    })->with([
        'later today' => ['2027-03-16 16:00', '2027-03-16 22:00', "onweer vanaf 16\u{00A0}u"],
        'tomorrow' => ['2027-03-17 06:30', '2027-03-17 12:00', 'onweer morgen vanaf 6:30'],
        'now, until tonight' => ['2027-03-16 12:00', '2027-03-16 22:00', "onweer tot 22\u{00A0}u"],
        'now, until tomorrow' => ['2027-03-16 12:00', '2027-03-17 04:00', "onweer tot morgen 4\u{00A0}u"],
        'now, without an end' => ['2027-03-16 12:00', null, 'onweer'],
    ]);

    it('leaves out warnings that ended or start more than 24 hours later', function () {
        $candidates = candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['warnings' => [
            new WeatherWarning(WarningLevel::Red, 'wind', brussels('2027-03-16 06:00'), brussels('2027-03-16 15:00')),
            new WeatherWarning(WarningLevel::Red, 'wind', brussels('2027-03-17 15:00'), brussels('2027-03-17 18:00')),
        ]]));

        expect($candidates)->not->toHaveKey('waarschuwing');
    });
});

describe('Regen', function () {
    it('shows when the rain of the next two hours starts and stops', function () {
        $rain = candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['rain' => radar('2027-03-16 14:50', [0, 0, 0, 0.3, 1.5, 6, 0.8])]))['regen'];

        expect($rain->score)->toBe(89)
            ->and($rain->widget->value)->toBe("15:20\u{00A0}–\u{2060}\u{00A0}16:00")
            ->and($rain->widget->rain->from)->toBe("15\u{00A0}u")
            ->and($rain->widget->rain->to)->toBe("17\u{00A0}u");
    });

    it('shows 12 bars of 10 minutes by default', function () {
        $rain = candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['rain' => radar('2027-03-16 15:00', [0, 10, 0.1])]))['regen'];

        expect($rain->widget->rain->bars)->toHaveCount(12)
            ->and($rain->widget->rain->bars[1]->height)->toBe(32)
            ->and($rain->widget->rain->bars[2]->height)->toBe(6)
            ->and($rain->score)->toBe(89);
    });

    it('scores a drizzle as urgent from 80', function () {
        expect(candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['rain' => radar('2027-03-16 15:00', [0, 0.1])]))['regen']->score)->toBe(80);
    });

    it('stays away when the two hours stay dry or under 0.1 mm per hour', function () {
        expect(candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['rain' => radar('2027-03-16 15:00', [0, 0.05])])))->not->toHaveKey('regen')
            ->and(candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['rain' => radar('2027-03-16 15:00', array_fill(12, 3, 5) + array_fill(0, 12, 0))])))->not->toHaveKey('regen');
    });

    it('stays away when the radar does not reach two hours ahead', function () {
        expect(candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['rain' => radar('2027-03-16 15:00', [3, 3, 3], steps: 6)])))->not->toHaveKey('regen')
            ->and(candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', ['rain' => radar('2027-03-16 15:10', [3, 3, 3])])))->not->toHaveKey('regen');
    });
});

describe('Wind', function () {
    it('shows the strongest wind of the next six hours from 5 Beaufort', function () {
        $moment = brussels('2027-03-16 15:00');

        $wind = candidates('2027-03-16 15:00', weatherAt('2027-03-16 15:00', [
            'hours' => [...hourly($moment, ['windSpeed' => 30, 'windBearing' => 180, 'windGust' => 55]), new HourForecast($moment->addHours(3), windSpeed: 64, windBearing: 248, windGust: 92)],
        ]))['wind'];

        expect($wind->score)->toBe(68)
            ->and($wind->widget->value)->toBe('8 Bft uit het westen')
            ->and($wind->widget->sub)->toBe('rukwinden 92 km/u');
    });

    it('has no sub line without gusts and follows the bound of config.yaml', function () {
        $weather = weatherAt('2027-03-16 15:00', ['current' => new CurrentWeather(8, WeatherCondition::Cloudy, 30, null, 45)]);

        expect(candidates('2027-03-16 15:00', $weather)['wind']->widget->value)->toBe('5 Bft uit het noordoosten')
            ->and(candidates('2027-03-16 15:00', $weather)['wind']->widget->sub)->toBeNull()
            ->and(candidates('2027-03-16 15:00', $weather)['wind']->score)->toBe(50);

        config(['frame.widgets.wind.from_beaufort' => 6]);

        expect(candidates('2027-03-16 15:00', $weather))->not->toHaveKey('wind');
    });

    it('names the gust now only when it shows the wind now', function () {
        $moment = brussels('2027-03-16 15:00');

        $now = weatherAt('2027-03-16 15:00', ['current' => new CurrentWeather(8, WeatherCondition::Cloudy, 45, 70, 270), 'hours' => hourly($moment, ['windSpeed' => 30])]);
        $later = weatherAt('2027-03-16 15:00', ['current' => new CurrentWeather(8, WeatherCondition::Cloudy, 30, 70, 270), 'hours' => hourly($moment, ['windSpeed' => 45])]);

        expect(candidates('2027-03-16 15:00', $now)['wind']->widget->sub)->toBe('rukwinden 70 km/u')
            ->and(candidates('2027-03-16 15:00', $later)['wind']->widget->value)->toBe('6 Bft')
            ->and(candidates('2027-03-16 15:00', $later)['wind']->widget->sub)->toBeNull();
    });
});

describe('Morgen', function () {
    it('appears from 17:00 with the weather of tomorrow', function (string $condition, float $max, float $rain, string $sub, int $score) {
        $moment = brussels('2027-07-20 17:00');

        $weather = weatherAt('2027-07-20 17:00', ['days' => [new DayForecast('2027-07-21', WeatherCondition::from($condition), $max, 15, $rain, windSpeed: 10)]]);

        $tomorrow = candidates('2027-07-20 17:00', $weather)['morgen'];

        expect($tomorrow->widget->value)->toBe(Text::degrees($max))
            ->and($tomorrow->widget->icon)->toBe("weather-{$condition}")
            ->and($tomorrow->widget->sub)->toBe($sub)
            ->and($tomorrow->score)->toBe($score)
            ->and(candidates('2027-07-20 16:00', $weather))->not->toHaveKey('morgen');
    })->with([
        'dry' => ['cloudy', 18, 0, 'droog', 45],
        'dry and sunny' => ['sunny', 22, 0, 'droog en zonnig', 45],
        'sunny and hot' => ['sunny', 30, 0, 'zonnig en heet', 60],
        'rain' => ['rain', 16, 6.4, '6 mm regen', 60],
        'thunder' => ['thunderstorm', 24, 2, '2 mm onweer', 45],
        'snow' => ['snow', -1, 4, 'sneeuw', 60],
    ]);
});

describe('Zonkracht', function () {
    it('shows the highest UV index of the rest of today from 6', function () {
        $moment = brussels('2027-07-14 10:00');

        $uv = candidates('2027-07-14 10:00', weatherAt('2027-07-14 10:00', [
            'hours' => [new HourForecast($moment, uvIndex: 4), new HourForecast($moment->setTime(13, 0), uvIndex: 7.6), new HourForecast($moment->addDay()->setTime(13, 0), uvIndex: 10)],
        ]))['zonkracht'];

        expect($uv->widget->value)->toBe('8')
            ->and($uv->widget->uvIndex)->toBe(8)
            ->and($uv->widget->accent)->toBe(WidgetAccent::Red)
            ->and($uv->score)->toBe(60);
    });

    it('stays away under the bound of config.yaml', function () {
        $weather = weatherAt('2027-07-14 10:00', ['current' => new CurrentWeather(25, WeatherCondition::Sunny, uvIndex: 5)]);

        expect(candidates('2027-07-14 10:00', $weather))->not->toHaveKey('zonkracht');

        config(['frame.widgets.uv_index.from_index' => 5]);

        expect(candidates('2027-07-14 10:00', $weather)['zonkracht']->score)->toBe(50);
    });
});

describe('Jarig', function () {
    it('names everyone with a birthday today', function () {
        config(['frame.birthdays' => [['name' => 'Oma', 'date' => '1950-03-16'], ['name' => 'Lotte', 'date' => '03-16'], ['name' => 'Jan', 'date' => '03-17']]]);

        $birthday = candidates('2027-03-16 08:00')['jarig'];

        expect($birthday->widget->value)->toBe('Oma, Lotte')
            ->and($birthday->widget->sub)->toBeNull()
            ->and($birthday->score)->toBe(70)
            ->and(candidates('2027-03-18 08:00'))->not->toHaveKey('jarig');
    });

    it('names the contacts with a birthday today too, the same person once', function () {
        iCloudAccounts(1);

        config(['frame.birthdays' => [['name' => 'Oma', 'date' => '1950-03-16']]]);

        storeContactBirthday(1, 'Lotte Janssens', '2016-03-16', family: true);
        storeContactBirthday(1, 'Maria Claes', '03-16', firstName: 'Oma');

        expect(candidates('2027-03-16 08:00')['jarig']->widget->value)->toBe('Oma, Lotte');
    });
});

describe('Lucht', function () {
    it('appears on bad days only, from the bound of config.yaml', function () {
        expect(candidates('2027-03-16 09:00', weatherAt('2027-03-16 09:00', ['airQualityIndex' => 60])))->not->toHaveKey('lucht');

        $air = candidates('2027-03-16 09:00', weatherAt('2027-03-16 09:00', ['airQualityIndex' => 85]))['lucht'];

        expect($air->widget->value)->toBe('Zeer slecht')
            ->and($air->widget->accent)->toBe(WidgetAccent::Red)
            ->and($air->score)->toBe(62);
    });
});

describe('Pollen', function () {
    it('names the plants at the highest level from hoog', function () {
        $pollen = candidates('2027-05-25 09:00', weatherAt('2027-05-25 09:00', ['pollen' => [
            new PollenReading('berk', PollenLevel::High),
            new PollenReading('gras', PollenLevel::High),
            new PollenReading('eik', PollenLevel::Moderate),
        ]]))['pollen'];

        expect($pollen->widget->value)->toBe('Berk, gras: hoog')
            ->and($pollen->widget->accent)->toBe(WidgetAccent::Red)
            ->and($pollen->score)->toBe(55)
            ->and(candidates('2027-05-25 09:00', weatherAt('2027-05-25 09:00', ['pollen' => [new PollenReading('gras', PollenLevel::VeryHigh)]]))['pollen']->score)->toBe(65);
    });

    it('stays away under hoog', function () {
        $weather = weatherAt('2027-05-25 09:00', ['pollen' => [new PollenReading('gras', PollenLevel::Moderate), new PollenReading('eik', null)]]);

        expect(candidates('2027-05-25 09:00', $weather))->not->toHaveKey('pollen');
    });
});

describe('Zon, Maan and Daglicht', function () {
    it('shows sunrise and sunset of the location with the moment of the frame', function () {
        $sun = candidates('2026-12-21 10:00')['zon'];

        expect($sun->widget->sun->rise)->toBe('08:42')
            ->and($sun->widget->sun->set)->toBe('16:38')
            ->and($sun->widget->sun->now)->toBe('10:00')
            ->and($sun->score)->toBe(25);
    });

    it('names the moon phase and scores full and new moon higher', function (string $day, string $value, ?string $sub, int $score) {
        $moon = candidates("{$day} 10:00")['maan'];

        expect($moon->widget->value)->toBe($value)
            ->and($moon->widget->sub)->toBe($sub)
            ->and($moon->score)->toBe($score);
    })->with([
        ['2026-12-24', 'Volle maan', null, 35],
        ['2026-12-09', 'Nieuwe maan', null, 35],
        ['2026-12-17', 'Eerste kwartier', 'wassende maan', 20],
        ['2026-12-30', 'Laatste kwartier', 'afnemende maan', 20],
        ['2026-12-27', 'Afnemende maan', null, 10],
    ]);

    it('says heldere nacht at full moon when the evening is clear', function () {
        $weather = weatherAt('2026-12-24 16:00', ['hours' => hourly(brussels('2026-12-24 16:00'), ['condition' => WeatherCondition::ClearNight])]);

        expect(candidates('2026-12-24 16:00', $weather)['maan']->widget->sub)->toBe('heldere nacht');
    });

    it('shows the length of the day and the difference with yesterday, higher around the solstices', function (string $day, string $value, string $sub, int $score) {
        $daylight = candidates("{$day} 10:00")['daglicht'];

        expect($daylight->widget->value)->toBe($value)
            ->and($daylight->widget->sub)->toBe($sub)
            ->and($daylight->score)->toBe($score);
    })->with([
        'the shortest day' => ['2026-12-21', '7 u 56', 'even lang als gisteren', 35],
        'five days later' => ['2026-12-26', '7 u 57', 'even lang als gisteren', 25],
        'a winter day' => ['2027-01-14', '8 u 24', '2 min langer dan gisteren', 15],
        'an autumn day' => ['2027-10-12', '10 u 57', '4 min korter dan gisteren', 15],
        'the longest day' => ['2027-06-21', '16 u 31', 'even lang als gisteren', 35],
    ]);
});

describe('Batterij', function () {
    it('appears below the voltage of config.yaml with a rough percentage', function () {
        expect(candidates('2027-03-16 10:00', batteryMv: 3500))->not->toHaveKey('batterij')
            ->and(candidates('2027-03-16 10:00', batteryMv: 3420)['batterij']->widget->value)->toBe('14%')
            ->and(candidates('2027-03-16 10:00', batteryMv: 3200)['batterij']->widget->value)->toBe('0%');
    });
});

/** @param array<int, string> $items */
function groceryList(array $items): GroceryList
{
    return new GroceryList(brussels('2027-03-16 09:55'), $items);
}

/** @param array<string, array<int, string>> $days */
function garbageSchedule(array $days): GarbageSchedule
{
    return new GarbageSchedule(brussels('2027-03-08 06:00'), collect($days)
        ->flatMap(fn (array $types, string $date) => collect($types)->map(fn (string $type) => new GarbageCollection($date, $type)))
        ->values()
        ->all());
}

describe('Boodschappen', function () {
    it('shows up to three items by name', function () {
        $groceries = candidates('2027-03-16 10:00', groceries: groceryList(['Kokosmelk', 'Koriander']))['boodschappen'];

        expect($groceries->widget->layout)->toBe(WidgetLayout::Lines)
            ->and($groceries->widget->lines)->toBe(['Kokosmelk', 'Koriander'])
            ->and($groceries->widget->value)->toBeNull()
            ->and($groceries->score)->toBe(63);
    });

    it('shows three items by name, also with long names, and a fourth as a count', function () {
        $three = candidates('2027-03-16 10:00', groceries: groceryList(['Kokosmelk', 'Wasverzachternavulling', 'Glutenvrije havermout van de biowinkel']))['boodschappen'];
        $four = candidates('2027-03-16 10:00', groceries: groceryList(['Kokosmelk', 'Wasverzachternavulling', 'Koriander', 'Rijst']))['boodschappen'];

        expect($three->widget->layout)->toBe(WidgetLayout::Lines)
            ->and($three->widget->lines)->toBe(['Kokosmelk', 'Wasverzachternavulling', 'Glutenvrije havermout van de biowinkel'])
            ->and($four->widget->layout)->toBe(WidgetLayout::Value)
            ->and($four->widget->value)->toBe('4');
    });

    it('shows more items as a count, with a lower score for a longer list', function () {
        $four = candidates('2027-03-16 10:00', groceries: groceryList(array_fill(0, 4, 'Appels')))['boodschappen'];
        $twelve = candidates('2027-03-16 10:00', groceries: groceryList(array_fill(0, 12, 'Appels')))['boodschappen'];

        expect($four->widget->layout)->toBe(WidgetLayout::Value)
            ->and($four->widget->value)->toBe('4')
            ->and($four->widget->sub)->toBe('op de lijst')
            ->and($four->score)->toBe(60)
            ->and($twelve->widget->value)->toBe('12')
            ->and($twelve->score)->toBe(45);
    });

    it('scores from 65 at the minimum to 40 at the maximum of config.yaml', function () {
        config(['frame.groceries.minimum' => 2, 'frame.groceries.maximum' => 6]);

        expect(candidates('2027-03-16 10:00', groceries: groceryList(['Melk'])))->not->toHaveKey('boodschappen')
            ->and(candidates('2027-03-16 10:00', groceries: groceryList(['Melk', 'Brood']))['boodschappen']->score)->toBe(65)
            ->and(candidates('2027-03-16 10:00', groceries: groceryList(array_fill(0, 6, 'Melk')))['boodschappen']->score)->toBe(40)
            ->and(candidates('2027-03-16 10:00', groceries: groceryList(array_fill(0, 7, 'Melk'))))->not->toHaveKey('boodschappen');

        config(['frame.groceries.minimum' => 3, 'frame.groceries.maximum' => 3]);

        expect(candidates('2027-03-16 10:00', groceries: groceryList(['Melk', 'Brood', 'Kaas']))['boodschappen']->score)->toBe(65);
    });

    it('does not appear for an empty list or without a list', function () {
        expect(candidates('2027-03-16 10:00', groceries: groceryList([])))->not->toHaveKey('boodschappen')
            ->and(candidates('2027-03-16 10:00'))->not->toHaveKey('boodschappen');
    });
});

describe('Afval', function () {
    it('appears the day before a collection, higher in the evening, and not on the collection day itself', function (string $moment, ?int $score) {
        $candidates = candidates($moment, garbage: garbageSchedule(['2027-03-09' => ['PMD']]));

        expect($candidates['afval']->score ?? null)->toBe($score);

        if ($score !== null) {
            expect($candidates['afval']->widget->value)->toBe('PMD')
                ->and($candidates['afval']->widget->layout)->toBe(WidgetLayout::Text)
                ->and($candidates['afval']->widget->sub)->toBeNull();
        }
    })->with([
        'two days before' => ['2027-03-07 20:00', null],
        'the morning before' => ['2027-03-08 07:00', 80],
        'just before the evening' => ['2027-03-08 17:59', 80],
        'the evening before' => ['2027-03-08 18:00', 90],
        'late in the evening' => ['2027-03-08 23:00', 90],
        'just after midnight' => ['2027-03-09 00:00', null],
        'the morning itself' => ['2027-03-09 06:00', null],
        'the day after' => ['2027-03-10 10:00', null],
    ]);

    it('follows the days and hours of config.yaml', function () {
        config(['frame.garbage.days_before' => 3, 'frame.garbage.evening_from_hour' => 20]);

        $schedule = garbageSchedule(['2027-03-09' => ['PMD']]);

        expect(candidates('2027-03-06 10:00', garbage: $schedule)['afval']->score)->toBe(60)
            ->and(candidates('2027-03-05 10:00', garbage: $schedule))->not->toHaveKey('afval')
            ->and(candidates('2027-03-08 19:00', garbage: $schedule)['afval']->score)->toBe(80)
            ->and(candidates('2027-03-08 20:00', garbage: $schedule)['afval']->score)->toBe(90)
            ->and(candidates('2027-03-09 06:00', garbage: $schedule))->not->toHaveKey('afval');

        config(['frame.garbage.days_before' => 0]);

        expect(candidates('2027-03-08 20:00', garbage: $schedule))->not->toHaveKey('afval')
            ->and(candidates('2027-03-09 06:00', garbage: $schedule))->not->toHaveKey('afval');
    });

    it('shows every type of the next collection day with its short name', function () {
        $afval = candidates('2027-03-08 19:00', garbage: garbageSchedule([
            '2027-03-09' => ['PMD', 'Papier', 'Kerstbomen'],
            '2027-03-10' => ['Glas'],
        ]))['afval'];

        expect($afval->widget->value)->toBe('PMD, Papier en karton, Kerstbomen');
    });

    it('uses the names of config.yaml and leaves out the ignored types', function () {
        config(['frame.garbage.names' => ['kerstbomen' => 'Kerstboom', 'PMD' => 'Plastic'], 'frame.garbage.ignore' => ['restafval', 'GFT']]);

        expect(candidates('2027-03-08 19:00', garbage: garbageSchedule(['2027-03-09' => ['GFT', 'Restafval', 'PMD', 'Kerstbomen']]))['afval']->widget->value)->toBe('Plastic, Kerstboom')
            ->and(candidates('2027-03-08 19:00', garbage: garbageSchedule(['2027-03-09' => ['GFT', 'Restafval'], '2027-03-16' => ['PMD']])))->not->toHaveKey('afval');
    });

    it('skips the collection of today and shows the next one', function () {
        config(['frame.garbage.days_before' => 2]);

        expect(candidates('2027-03-09 06:00', garbage: garbageSchedule(['2027-03-09' => ['PMD'], '2027-03-11' => ['Papier']]))['afval']->widget->value)->toBe('Papier en karton');
    });

    it('counts days on dates over the clock change', function () {
        expect(candidates('2027-03-27 20:00', garbage: garbageSchedule(['2027-03-28' => ['PMD']]))['afval']->score)->toBe(90)
            ->and(candidates('2027-10-30 20:00', garbage: garbageSchedule(['2027-10-31' => ['PMD']]))['afval']->score)->toBe(90);
    });

    it('does not appear without collections', function () {
        expect(candidates('2027-03-08 19:00'))->not->toHaveKey('afval');
    });
});

describe('Why a widget has nothing', function () {
    it('gives the reason of its provider', function (string $moment, ?Closure $weather, string $kind, WidgetOutcome $outcome, string $reason) {
        $answer = app(GatherWidgetCandidatesAction::class)->outcomes(new WidgetContext(brussels($moment), $weather?->__invoke($moment), groceries: groceryList([]), garbage: garbageSchedule(['2027-03-16' => ['PMD'], '2027-03-23' => ['Papier']])))[$kind];

        expect($answer)->toBeInstanceOf(NoWidget::class)
            ->and($answer->outcome)->toBe($outcome)
            ->and($answer->reason)->toBe($reason);
    })->with([
        'no weather' => ['2027-03-16 15:00', null, 'regen', WidgetOutcome::SourceMissing, 'weather'],
        'a dry radar' => ['2027-03-16 15:00', fn (string $moment) => weatherAt($moment, ['rain' => radar($moment, [])]), 'regen', WidgetOutcome::NothingToReport, 'Dry on the radar for the next 2 hours.'],
        'light wind' => ['2027-03-16 15:00', fn (string $moment) => weatherAt($moment), 'wind', WidgetOutcome::BelowThreshold, 'At most 2 Bft now and in the next 6 hours. It shows from 5 Bft.'],
        'before 17:00' => ['2027-03-16 15:00', fn (string $moment) => weatherAt($moment), 'morgen', WidgetOutcome::OutsideItsTime, 'Shows from 17:00.'],
        'an empty list' => ['2027-03-16 15:00', null, 'boodschappen', WidgetOutcome::NothingToReport, 'The shopping list was empty.'],
        'collected today' => ['2027-03-16 08:00', null, 'afval', WidgetOutcome::OutsideItsTime, 'Collected today (PMD): the bins are out, so it no longer shows. Next: Papier en karton on Tue 23 Mar, it shows from the day before.'],
        'no battery voltage' => ['2027-03-16 15:00', null, 'batterij', WidgetOutcome::SourceMissing, 'battery voltage'],
        'Vanavond' => ['2027-03-16 15:00', null, 'vanavond', WidgetOutcome::NotConnected, 'Not connected to any source yet.'],
    ]);
});
