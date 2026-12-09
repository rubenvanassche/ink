<?php

namespace App\Frame\Widgets;

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Icons\WeatherCondition;
use App\Garbage\GarbageCollection;
use App\Garbage\GarbageSchedule;
use App\Groceries\GroceryList;
use App\Weather\CurrentWeather;
use App\Weather\DayForecast;
use App\Weather\Enums\Plant;
use App\Weather\Enums\WarningLevel;
use App\Weather\Enums\WarningType;
use App\Weather\HourForecast;
use App\Weather\PollenReading;
use App\Weather\RainForecast;
use App\Weather\RainStep;
use App\Weather\WeatherReport;
use App\Weather\WeatherWarning;
use Carbon\CarbonImmutable;

/*
 * Invented situations (weather, a shopping list, garbage collections), so the band preview can
 * show how the band chooses between its candidates, and every widget once. All values are made
 * up.
 */
class BandSituations
{
    /** @return array<string, BandSituation> */
    public function all(): array
    {
        return collect([
            $this->heatWave(),
            $this->storm(),
            $this->heavyRainSoon(),
            $this->calmWinterDay(),
            $this->pollenSeason(),
            $this->badAir(),
            $this->birthdayAndLowBattery(),
            $this->longShoppingList(),
            $this->shortShoppingList(),
            $this->collectionTomorrow(),
            $this->twoCollections(),
            $this->listCollectionAndRain(),
        ])->keyBy(fn (BandSituation $situation) => $situation->slug)->all();
    }

    public function find(string $slug): ?BandSituation
    {
        return $this->all()[$slug] ?? null;
    }

    /**
     * The rain widget for light rain, a shower and a downpour, and for the widest times it can
     * show: the rain of the next two hours from the KMI radar in steps of 10 minutes.
     *
     * @return array<string, WidgetContext>
     */
    public function rainExamples(): array
    {
        return collect([
            'Light rain' => ['2027-03-16 15:00', [0, 0.1, 0.2, 0.4, 0.3, 0.2, 0.1]],
            'A shower' => ['2027-05-04 13:00', [0, 0, 0, 0, 0.8, 2.5, 4, 1.6, 0.4]],
            'A downpour' => ['2027-07-28 17:00', [0, 0, 1.5, 9, 15, 12, 5, 0.8]],
            'Late evening' => ['2027-03-16 23:00', [0, 0, 0, 0, 0, 1.2, 3, 2, 1, 0.5]],
            'Two hours of rain' => ['2027-10-20 20:00', array_fill(0, 12, 1.4)],
            'Wide digits' => ['2027-10-20 18:00', [0, 0, 0, 0, 0.6, 1, 2, 3, 2, 1, 0.6, 0.3]],
        ])->map(function (array $example) {
            $moment = $this->moment($example[0]);

            return new WidgetContext($moment, new WeatherReport($moment->subMinutes(5), rain: $this->rain($moment, $example[1])));
        })->all();
    }

    /**
     * The pollen widget at each level, in the colours of the KMI.
     *
     * @return array<string, WidgetContext>
     */
    public function pollenExamples(): array
    {
        return collect(PollenLevel::cases())
            ->mapWithKeys(function (PollenLevel $level) {
                $moment = $this->moment('2027-05-25 09:00');

                return [$level->value => new WidgetContext($moment, new WeatherReport($moment, pollen: [new PollenReading(Plant::Grass, $level)]))];
            })
            ->all();
    }

    /**
     * Boodschappen at a few lengths of the list, with long names that shrink or, too long at
     * the smallest size, end with an ellipsis.
     *
     * @return array<string, WidgetContext>
     */
    public function groceryExamples(): array
    {
        $moment = $this->moment('2027-03-03 16:00');

        return collect([
            'One item' => ['Bakpapier'],
            'One long word' => ['Zonnebloempitten'],
            'One word too long for a line' => ['Wasverzachternavulling'],
            'One long phrase' => ['Glutenvrije havermout van de biowinkel'],
            'Two items, the first long' => ['Zonnebloempitten', 'Koriander'],
            'Three items, one too long' => ['Kokosmelk', 'Wasverzachternavulling', 'Koriander'],
            'Four items' => ['Kokosmelk', 'Koriander', 'Bakpapier', 'Rijst'],
            'Twelve items' => array_fill(0, 12, 'Appels'),
        ])->map(fn (array $items) => new WidgetContext($moment, groceries: $this->groceries($moment, $items)))->all();
    }

    /**
     * Afval for one, two and three waste types on a day, and a name of Home Assistant that has
     * no short name.
     *
     * @return array<string, WidgetContext>
     */
    public function garbageExamples(): array
    {
        $moment = $this->moment('2027-03-08 19:00');

        return collect([
            'PMD' => ['PMD'],
            'Papier' => ['Papier'],
            'Two types' => ['PMD', 'Papier'],
            'Three types' => ['GFT', 'Restafval', 'PMD'],
            'Unknown type' => ['Kerstbomen'],
        ])->map(fn (array $types) => new WidgetContext($moment, garbage: $this->garbage($moment, ['2027-03-09' => $types])))->all();
    }

    /**
     * The score of Afval for a PMD collection on Tuesday 9 March 2027, from the weekend before
     * to the collection day itself, when it no longer shows.
     *
     * @return array<string, WidgetContext>
     */
    public function garbageTimeline(): array
    {
        return collect(['2027-03-06 20:00', '2027-03-07 20:00', '2027-03-08 07:00', '2027-03-08 17:00', '2027-03-08 18:00', '2027-03-08 23:00', '2027-03-09 06:00'])
            ->mapWithKeys(function (string $time) {
                $moment = $this->moment($time);

                return [$moment->locale('en')->isoFormat('ddd D MMM HH:mm') => new WidgetContext($moment, garbage: $this->garbage($moment, ['2027-03-09' => ['PMD']]))];
            })
            ->all();
    }

    protected function longShoppingList(): BandSituation
    {
        $moment = $this->moment('2027-01-26 10:00');

        return new BandSituation('lange-lijst', 'A long shopping list on a quiet day', 'Fourteen items: the trip is planned, so Boodschappen scores low and shows the count. On a quiet day it still beats the fillers.', $moment, $this->quietWeather($moment), groceries: $this->groceries($moment, [
            'Melk', 'Brood', 'Kaas', 'Appels', 'Wortelen', 'Rijst', 'Pasta', 'Tomaten', 'Yoghurt', 'Eieren', 'Koffie', 'Wasmiddel', 'Bananen', 'Boter',
        ]));
    }

    protected function shortShoppingList(): BandSituation
    {
        $moment = $this->moment('2027-03-03 16:00');

        return new BandSituation('korte-lijst', 'Two things the shop did not have', 'Two items left on the list after the shopping: they show by name and score high. The second name is too long for its line at 24 pixels, so both names shrink, and it ends with an ellipsis at 18 pixels.', $moment, $this->quietWeather($moment), groceries: $this->groceries($moment, [
            'Kokosmelk', 'Glutenvrije havermout van de biowinkel',
        ]));
    }

    protected function collectionTomorrow(): BandSituation
    {
        $moment = $this->moment('2027-03-08 19:00');

        return new BandSituation('ophaling-morgen', 'Collection tomorrow, in the evening', 'PMD is collected on Tuesday morning. On Monday evening, from 18:00, Afval scores 90.', $moment, $this->quietWeather($moment), garbage: $this->garbage($moment, [
            '2027-03-09' => ['PMD'],
            '2027-03-16' => ['Papier'],
        ]));
    }

    protected function twoCollections(): BandSituation
    {
        $moment = $this->moment('2027-03-15 08:00');

        return new BandSituation('twee-ophalingen', 'Two collections on one day, the morning before', 'PMD and paper are both collected on Tuesday. On Monday morning Afval scores 80 and shows both, with the short name of Papier.', $moment, $this->quietWeather($moment), garbage: $this->garbage($moment, [
            '2027-03-16' => ['PMD', 'Papier'],
        ]));
    }

    protected function listCollectionAndRain(): BandSituation
    {
        $moment = $this->moment('2027-03-22 18:00');

        return new BandSituation('lijst-afval-en-regen', 'A short list, a collection tomorrow and rain', 'A shower within the hour, PMD tomorrow morning, three items on the list and Morgen from 17:00: five candidates for three columns.', $moment, new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(9, WeatherCondition::Cloudy, 20, null, 220, 0),
            days: $this->days($moment, [[WeatherCondition::Showers, 11, 5, 4, 20], [WeatherCondition::Rain, 10, 6, 7, 25]]),
            hours: $this->hours($moment, WeatherCondition::Showers, 9, 1, 20, [0]),
            rain: $this->rain($moment, [0, 0, 0.3, 1.5, 3, 2, 0.6, 0.2, 0, 0, 0, 0]),
            warnings: [],
            pollen: [],
        ), groceries: $this->groceries($moment, ['Kokosmelk', 'Koriander', 'Bakpapier']), garbage: $this->garbage($moment, [
            '2027-03-23' => ['PMD'],
        ]));
    }

    protected function quietWeather(CarbonImmutable $moment): WeatherReport
    {
        return new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(7, WeatherCondition::PartlyCloudy, 12, null, 240, 0),
            days: $this->days($moment, [[WeatherCondition::PartlyCloudy, 9, 2, 0, 12], [WeatherCondition::Cloudy, 10, 3, 0, 14]]),
            hours: $this->hours($moment, WeatherCondition::PartlyCloudy, 7, 0, 12, [0]),
            rain: $this->rain($moment, []),
            warnings: [],
            pollen: [],
        );
    }

    /** @param array<int, string> $items */
    protected function groceries(CarbonImmutable $moment, array $items): GroceryList
    {
        return new GroceryList('todo.boodschappen', $moment->subMinutes(5), $items);
    }

    /** @param array<string, array<int, string>> $days  the waste types per date */
    protected function garbage(CarbonImmutable $moment, array $days): GarbageSchedule
    {
        return new GarbageSchedule('calendar.afval', $moment->subMinutes(5), collect($days)
            ->flatMap(fn (array $types, string $date) => collect($types)->map(fn (string $type) => new GarbageCollection($date, $type)))
            ->values()
            ->all());
    }

    protected function heatWave(): BandSituation
    {
        $moment = $this->moment('2027-07-14 14:00');

        return new BandSituation('hittegolf', 'Heat wave with a high UV index', 'A code geel for heat, UV index 8 this afternoon, no wind.', $moment, new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(31, WeatherCondition::Sunny, 8, null, 90, 7),
            days: $this->days($moment, [[WeatherCondition::Sunny, 33, 19, 0, 10], [WeatherCondition::Sunny, 34, 21, 0, 12]]),
            hours: $this->hours($moment, WeatherCondition::Sunny, 31, 0, 8, [8, 8, 7, 5, 3, 1]),
            rain: $this->rain($moment, []),
            warnings: [new WeatherWarning(WarningLevel::Yellow, WarningType::Heat, $moment->setTime(12, 0), $moment->setTime(22, 0))],
            pollen: [new PollenReading(Plant::Grass, PollenLevel::Moderate)],
            airQualityIndex: 45,
        ));
    }

    protected function storm(): BandSituation
    {
        $moment = $this->moment('2027-02-18 16:00');

        return new BandSituation('storm', 'Storm with code oranje', 'Wind force 9 from the south west, gusts of 110 km/h, showers on the radar.', $moment, new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(9, WeatherCondition::Rain, 72, 110, 235, 0),
            days: $this->days($moment, [[WeatherCondition::Rain, 10, 6, 14, 70], [WeatherCondition::Showers, 8, 4, 6, 45]]),
            hours: $this->hours($moment, WeatherCondition::Rain, 9, 1.5, 78, [0], gust: 110, bearing: 235),
            rain: $this->rain($moment, [0.4, 1.2, 2.5, 3, 1.8, 0.6, 0.2, 0, 0, 0, 0.3, 0.8]),
            warnings: [new WeatherWarning(WarningLevel::Orange, WarningType::Wind, $moment->setTime(12, 0), $moment->addDay()->setTime(4, 0))],
            pollen: [],
        ));
    }

    protected function heavyRainSoon(): BandSituation
    {
        $moment = $this->moment('2027-10-12 15:00');

        return new BandSituation('zware-regen', 'Heavy rain soon', 'Dry for half an hour, then a downpour of up to 8 mm per hour.', $moment, new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(14, WeatherCondition::Cloudy, 18, null, 200, 1),
            days: $this->days($moment, [[WeatherCondition::Rain, 15, 10, 12, 20], [WeatherCondition::PartlyCloudy, 14, 8, 0, 15]]),
            hours: $this->hours($moment, WeatherCondition::Rain, 14, 4, 20, [1, 0]),
            rain: $this->rain($moment, [0, 0, 0, 0.6, 3.5, 8, 6.5, 2.2, 0.8, 0.2, 0, 0]),
            warnings: [],
            pollen: [],
        ));
    }

    protected function calmWinterDay(): BandSituation
    {
        $moment = $this->moment('2027-01-22 10:00');

        return new BandSituation('rustige-winterdag', 'A calm winter day at full moon', 'Nothing to report: Weer and the fillers. The previous frame showed the same band, so those widgets carry the stability bonus.', $moment, new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(2, WeatherCondition::PartlyCloudy, 9, null, 90, 0),
            days: $this->days($moment, [[WeatherCondition::PartlyCloudy, 4, -2, 0, 10], [WeatherCondition::Cloudy, 5, 0, 0.2, 12]]),
            hours: $this->hours($moment, WeatherCondition::PartlyCloudy, 2, 0, 9, [0]),
            rain: $this->rain($moment, []),
            warnings: [],
            pollen: [],
        ), previous: [WidgetKind::Weather, WidgetKind::Sun, WidgetKind::Moon, WidgetKind::Daylight]);
    }

    protected function pollenSeason(): BandSituation
    {
        $moment = $this->moment('2027-05-25 17:00');

        return new BandSituation('pollen', 'Pollen season, the evening before a hot day', 'Grass pollen hoog (red, as KMI colours it), birch matig; from 17:00 Morgen shows tomorrow.', $moment, new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(21, WeatherCondition::PartlyCloudy, 12, null, 60, 4),
            days: $this->days($moment, [[WeatherCondition::PartlyCloudy, 22, 11, 0, 12], [WeatherCondition::Sunny, 27, 13, 0, 10]]),
            hours: $this->hours($moment, WeatherCondition::PartlyCloudy, 21, 0, 12, [3, 2, 1, 0]),
            rain: $this->rain($moment, []),
            warnings: [],
            pollen: [new PollenReading(Plant::Grass, PollenLevel::High), new PollenReading(Plant::Birch, PollenLevel::Moderate), new PollenReading(Plant::Oak, null)],
        ));
    }

    protected function badAir(): BandSituation
    {
        $moment = $this->moment('2027-03-10 09:00');

        return new BandSituation('slechte-lucht', 'Bad air quality', 'Fog without wind, air quality index 85 (zeer slecht). Home Assistant has no air quality today, so this only shows with invented data.', $moment, new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(6, WeatherCondition::Fog, 3, null, 120, 1),
            days: $this->days($moment, [[WeatherCondition::Fog, 11, 3, 0, 5], [WeatherCondition::PartlyCloudy, 13, 4, 0, 8]]),
            hours: $this->hours($moment, WeatherCondition::Fog, 6, 0, 3, [1, 2, 3, 3, 2, 1]),
            rain: $this->rain($moment, []),
            warnings: [],
            pollen: [],
            airQualityIndex: 85,
        ));
    }

    protected function birthdayAndLowBattery(): BandSituation
    {
        $moment = $this->moment('2027-04-03 08:00');

        return new BandSituation('jarig-en-batterij', 'A birthday, a low battery and wind', 'Jarig from the birthdays of config.yaml (here an invented one), Batterij pinned to the last column at 3420 mV, wind force 6.', $moment, new WeatherReport(
            fetchedAt: $moment->subMinutes(5),
            current: new CurrentWeather(9, WeatherCondition::Cloudy, 42, 65, 300, 1),
            days: $this->days($moment, [[WeatherCondition::Showers, 12, 5, 3, 40], [WeatherCondition::PartlyCloudy, 13, 4, 0, 20]]),
            hours: $this->hours($moment, WeatherCondition::Cloudy, 9, 0, 44, [1, 2, 3], gust: 65, bearing: 300),
            rain: $this->rain($moment, []),
            warnings: [],
            pollen: [],
        ), batteryMv: 3420, birthdays: [['name' => 'Oma', 'date' => '1950-04-03']]);
    }

    protected function moment(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, config('frame.schedule.timezone'));
    }

    /**
     * Today and tomorrow: condition, maximum, minimum, rain in mm, wind in km/h.
     *
     * @param  array<int, array{WeatherCondition, float, float, float, float}>  $days
     * @return array<int, DayForecast>
     */
    protected function days(CarbonImmutable $moment, array $days): array
    {
        return collect($days)
            ->map(fn (array $day, int $offset) => new DayForecast(
                date: $moment->addDays($offset)->format('Y-m-d'),
                condition: $day[0],
                maxTemperature: $day[1],
                minTemperature: $day[2],
                precipitation: $day[3],
                windSpeed: $day[4],
                windBearing: 240,
            ))
            ->all();
    }

    /**
     * 24 hours from the hour of `$moment`, with the UV index of the first hours (0 after).
     *
     * @param  array<int, float>  $uvIndexes
     * @return array<int, HourForecast>
     */
    protected function hours(CarbonImmutable $moment, WeatherCondition $condition, float $temperature, float $rain, float $wind, array $uvIndexes, ?float $gust = null, float $bearing = 240): array
    {
        return collect(range(0, 23))
            ->map(fn (int $hour) => new HourForecast(
                time: $moment->startOfHour()->addHours($hour),
                condition: $condition,
                temperature: $temperature - $hour / 4,
                precipitation: $rain,
                windSpeed: $wind,
                windGust: $gust,
                windBearing: $bearing,
                uvIndex: $uvIndexes[$hour] ?? 0,
            ))
            ->all();
    }

    /**
     * The radar for three hours in steps of 10 minutes; the intensities in mm per hour of the
     * first steps, dry after.
     *
     * @param  array<int, float>  $intensities
     */
    protected function rain(CarbonImmutable $moment, array $intensities): RainForecast
    {
        return new RainForecast(10, collect(range(0, 17))
            ->map(fn (int $step) => new RainStep($moment->addMinutes(10 * $step), $intensities[$step] ?? 0))
            ->all());
    }
}
