<?php

namespace App\HomeAssistant;

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Icons\WeatherCondition;
use App\Weather\CurrentWeather;
use App\Weather\DayForecast;
use App\Weather\Enums\AirQualityScale;
use App\Weather\Enums\Plant;
use App\Weather\Enums\WarningLevel;
use App\Weather\Enums\WarningType;
use App\Weather\HourForecast;
use App\Weather\PollenReading;
use App\Weather\RainForecast;
use App\Weather\RainStep;
use App\Weather\WeatherReport;
use App\Weather\WeatherSource;
use App\Weather\WeatherSourceException;
use App\Weather\WeatherWarning;
use Carbon\CarbonImmutable;
use Throwable;

/*
 * The weather from Home Assistant, and every assumption this application makes about its
 * answers. Nothing else reads them. Checked on 9 December 2026 against Home Assistant 2026.12.1
 * with the irm_kmi integration 0.3.4 (KMI) and the Met.no integration, except the warnings,
 * which were empty that day: their shape comes from the irm_kmi source code (unconfirmed).
 *
 * - GET /api/states/<weather entity>: the state is the condition (`rainy`, `partlycloudy`,
 *   ...), the attributes hold `temperature`, `wind_speed`, `wind_bearing` and, when known,
 *   `wind_gust_speed` and `uv_index`, in the units of `temperature_unit` and `wind_speed_unit`.
 *   A value that is unknown is left out, not null.
 * - POST /api/services/weather/get_forecasts?return_response with `type` daily or hourly gives
 *   {"service_response": {"<entity>": {"forecast": [...]}}}. Each item has `datetime`,
 *   `condition`, `temperature`, `precipitation` and `wind_speed`, and may have `templow`,
 *   `wind_bearing`, `wind_gust_speed` and `uv_index`. KMI gives a daily `datetime` as a date
 *   (`2026-12-09`), today first; Met.no as a moment in UTC. KMI has no UV index in its forecast
 *   and in December no UV index at all; Met.no has one per hour.
 * - POST /api/services/irm_kmi/get_forecasts_radar?return_response gives the rain radar of the
 *   next three to four hours in steps of 10 minutes: items with `datetime`, `precipitation`
 *   and `unit` (`mm/h`). Its source code also allows `mm/10min`, a bare list instead of the
 *   answer per entity, and `native_precipitation`; all three are read.
 * - The warning binary sensor of irm_kmi lists every current and coming warning in its
 *   attribute `warnings`: `slug`, `level` (1 yellow, 2 orange, 3 red), `starts_at` and
 *   `ends_at` (unconfirmed: no warning was active when this was checked).
 * - A pollen sensor of irm_kmi has the state `none`, `active`, `green`, `yellow`, `orange`,
 *   `red` or `purple`. The colours are the KMI scale from no pollen (green) to very high
 *   (purple); `active` means the season runs without a level.
 *
 * - The air quality sensor of the OpenWeatherMap integration (mode `air_pollution`) has
 *   `device_class: aqi`, no unit, and OpenWeatherMap's index 1 to 5 as its state (`"1"`);
 *   AirQualityScale converts it. Checked on 9 December 2026.
 * - The gust sensor of the OpenWeatherMap integration (mode `current`) has the gust now in the
 *   unit of `unit_of_measurement` (km/h); OpenWeatherMap leaves gusts out of most answers,
 *   and the state is then `unknown`. A weather entity as gust entity is read through its
 *   `wind_gust_speed` attribute instead.
 *
 * The main weather entity must answer; a rain, warning, UV, pollen, air quality or gust entity
 * that fails leaves its part unknown and adds a problem to the report. A state of `unknown` or
 * `unavailable` is no value, not a problem.
 */
class HomeAssistantWeather implements WeatherSource
{
    /** @var array<int, string> */
    protected array $problems = [];

    public function __construct(protected HomeAssistantClient $client) {}

    public function report(CarbonImmutable $moment): WeatherReport
    {
        $entity = config('frame.weather.entity');

        if (blank($entity)) {
            throw WeatherSourceException::notConfigured('weather.entity');
        }

        $this->problems = [];

        try {
            $state = $this->state($entity);
            $units = new HomeAssistantUnits($state['attributes'] ?? []);

            $daily = $this->forecast($entity, 'daily');
            $hourly = $this->forecast($entity, 'hourly');
        } catch (HomeAssistantException $exception) {
            throw new WeatherSourceException($exception->getMessage());
        }

        [$uvNow, $uvByHour] = $this->uvIndex();

        $current = $this->current($state, $units);
        $current->uvIndex = $uvNow ?? $current->uvIndex;
        $current->windGust = $this->gust() ?? $current->windGust;

        return new WeatherReport(
            fetchedAt: $moment,
            current: $current,
            days: array_values(array_filter(array_map(fn (mixed $item) => $this->day($item, $units), $daily))),
            hours: array_values(array_filter(array_map(fn (mixed $item) => $this->hour($item, $units, $uvByHour), $hourly))),
            rain: $this->rain(),
            warnings: $this->warnings(),
            pollen: $this->pollen(),
            airQualityIndex: $this->airQualityIndex(),
            problems: $this->problems,
        );
    }

    /**
     * @return array<string, mixed>
     *
     * @throws HomeAssistantException
     */
    protected function state(string $entity): array
    {
        $state = $this->client->get("/api/states/{$entity}");

        if (! is_array($state) || ! array_key_exists('state', $state)) {
            throw HomeAssistantException::unexpectedAnswer("/api/states/{$entity}", 'expected a state.');
        }

        return $state;
    }

    /**
     * @return array<int, mixed>
     *
     * @throws HomeAssistantException
     */
    protected function forecast(string $entity, string $type): array
    {
        $answer = $this->client->callService('weather', 'get_forecasts', ['entity_id' => $entity, 'type' => $type], returnResponse: true);

        $items = $answer['service_response'][$entity]['forecast'] ?? null;

        if (! is_array($items)) {
            throw HomeAssistantException::unexpectedAnswer('/api/services/weather/get_forecasts', "expected a {$type} forecast for {$entity}.");
        }

        return $items;
    }

    /** @param array<string, mixed> $state */
    protected function current(array $state, HomeAssistantUnits $units): CurrentWeather
    {
        $attributes = $state['attributes'] ?? [];

        return new CurrentWeather(
            temperature: $units->temperature($attributes['temperature'] ?? null),
            condition: is_string($state['state']) ? WeatherCondition::fromHomeAssistant($state['state']) : null,
            windSpeed: $units->windSpeed($attributes['wind_speed'] ?? null),
            windGust: $units->windSpeed($attributes['wind_gust_speed'] ?? null),
            windBearing: $this->number($attributes['wind_bearing'] ?? null),
            uvIndex: $this->number($attributes['uv_index'] ?? null),
        );
    }

    protected function day(mixed $item, HomeAssistantUnits $units): ?DayForecast
    {
        $date = $this->localMoment($item['datetime'] ?? null);

        if ($date === null) {
            return null;
        }

        return new DayForecast(
            date: $date->format('Y-m-d'),
            condition: is_string($item['condition'] ?? null) ? WeatherCondition::fromHomeAssistant($item['condition']) : null,
            maxTemperature: $units->temperature($item['temperature'] ?? null),
            minTemperature: $units->temperature($item['templow'] ?? null),
            precipitation: $units->precipitation($item['precipitation'] ?? null),
            windSpeed: $units->windSpeed($item['wind_speed'] ?? null),
            windBearing: $this->number($item['wind_bearing'] ?? null),
            uvIndex: $this->number($item['uv_index'] ?? null),
        );
    }

    /** @param array<int, float> $uvByHour */
    protected function hour(mixed $item, HomeAssistantUnits $units, array $uvByHour): ?HourForecast
    {
        $time = $this->localMoment($item['datetime'] ?? null);

        if ($time === null) {
            return null;
        }

        return new HourForecast(
            time: $time,
            condition: is_string($item['condition'] ?? null) ? WeatherCondition::fromHomeAssistant($item['condition']) : null,
            temperature: $units->temperature($item['temperature'] ?? null),
            precipitation: $units->precipitation($item['precipitation'] ?? null),
            windSpeed: $units->windSpeed($item['wind_speed'] ?? null),
            windGust: $units->windSpeed($item['wind_gust_speed'] ?? null),
            windBearing: $this->number($item['wind_bearing'] ?? null),
            uvIndex: $this->number($item['uv_index'] ?? null) ?? $uvByHour[$time->getTimestamp()] ?? null,
        );
    }

    /**
     * The UV index now and per hour (by the timestamp of the hour), from the UV entity.
     *
     * @return array{?float, array<int, float>}
     */
    protected function uvIndex(): array
    {
        $entity = config('frame.weather.uv_entity');

        if (blank($entity)) {
            return [null, []];
        }

        try {
            $state = $this->state($entity);

            if (str_starts_with($entity, 'sensor.')) {
                return [$this->number($state['state']), []];
            }

            $byHour = collect($this->forecast($entity, 'hourly'))
                ->filter(fn (mixed $item) => $this->localMoment($item['datetime'] ?? null) !== null && $this->number($item['uv_index'] ?? null) !== null)
                ->mapWithKeys(fn (array $item) => [$this->localMoment($item['datetime'])->getTimestamp() => $this->number($item['uv_index'])])
                ->all();

            return [$this->number($state['attributes']['uv_index'] ?? null), $byHour];
        } catch (HomeAssistantException $exception) {
            $this->problems[] = "UV index: {$exception->getMessage()}";

            return [null, []];
        }
    }

    protected function airQualityIndex(): ?int
    {
        $entity = config('frame.weather.air_quality_entity');

        if (blank($entity)) {
            return null;
        }

        try {
            $value = $this->number($this->state($entity)['state']);
        } catch (HomeAssistantException $exception) {
            $this->problems[] = "Air quality: {$exception->getMessage()}";

            return null;
        }

        return $value === null ? null : AirQualityScale::from(config('frame.weather.air_quality_scale'))->toEuropeanIndex($value);
    }

    /*
     * The gust now, in km/h: the state of a sensor in its own unit, or the `wind_gust_speed`
     * attribute of a weather entity.
     */
    protected function gust(): ?float
    {
        $entity = config('frame.weather.gust_entity');

        if (blank($entity)) {
            return null;
        }

        try {
            $state = $this->state($entity);
        } catch (HomeAssistantException $exception) {
            $this->problems[] = "Wind gusts: {$exception->getMessage()}";

            return null;
        }

        $attributes = $state['attributes'] ?? [];

        if (str_starts_with($entity, 'weather.')) {
            return (new HomeAssistantUnits($attributes))->windSpeed($attributes['wind_gust_speed'] ?? null);
        }

        return (new HomeAssistantUnits(['wind_speed_unit' => $attributes['unit_of_measurement'] ?? 'km/h']))->windSpeed($state['state']);
    }

    protected function rain(): ?RainForecast
    {
        $entity = config('frame.weather.rain_entity');

        if (blank($entity)) {
            return null;
        }

        try {
            $answer = $this->client->callService('irm_kmi', 'get_forecasts_radar', ['entity_id' => $entity], returnResponse: true);
        } catch (HomeAssistantException $exception) {
            $this->problems[] = "Rain radar: {$exception->getMessage()}";

            return null;
        }

        $response = $answer['service_response'] ?? null;
        $items = $response[$entity]['forecast'] ?? $response;

        if (! is_array($items) || ! array_is_list($items)) {
            $this->problems[] = 'Rain radar: the answer of irm_kmi.get_forecasts_radar has no list of steps.';

            return null;
        }

        $steps = collect($items)
            ->map(function (mixed $item) {
                $time = $this->localMoment($item['datetime'] ?? null);
                $amount = $this->number($item['precipitation'] ?? $item['native_precipitation'] ?? null);

                if ($time === null || $amount === null) {
                    return null;
                }

                return new RainStep($time, ($item['unit'] ?? 'mm/h') === 'mm/10min' ? $amount * 6 : $amount);
            })
            ->filter()
            ->sortBy(fn (RainStep $step) => $step->time->getTimestamp())
            ->values();

        if ($steps->count() < 2) {
            return null;
        }

        return new RainForecast((int) round(($steps[1]->time->getTimestamp() - $steps[0]->time->getTimestamp()) / 60), $steps->all());
    }

    /** @return ?array<int, WeatherWarning> */
    protected function warnings(): ?array
    {
        $entity = config('frame.weather.warning_entity');

        if (blank($entity)) {
            return null;
        }

        try {
            $warnings = $this->state($entity)['attributes']['warnings'] ?? null;
        } catch (HomeAssistantException $exception) {
            $this->problems[] = "Warnings: {$exception->getMessage()}";

            return null;
        }

        if (! is_array($warnings)) {
            $this->problems[] = "Warnings: {$entity} has no attribute warnings.";

            return null;
        }

        return collect($warnings)
            ->map(function (mixed $warning) {
                $level = WarningLevel::tryFrom((int) ($warning['level'] ?? 0));
                $from = $this->localMoment($warning['starts_at'] ?? null);

                if ($level === null || $from === null) {
                    return null;
                }

                return new WeatherWarning($level, $this->warningType((string) ($warning['slug'] ?? '')), $from, $this->localMoment($warning['ends_at'] ?? null));
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function warningType(string $slug): WarningType
    {
        return match ($slug) {
            'wind' => WarningType::Wind,
            'rain' => WarningType::Rain,
            'ice_or_snow' => WarningType::SnowOrIce,
            'thunder', 'thunder_wind_rain', 'thunderstorm_strong_gusts', 'thunderstorm_large_rainfall' => WarningType::Thunder,
            'fog' => WarningType::Fog,
            'cold', 'coldspell' => WarningType::Cold,
            'heat' => WarningType::Heat,
            'storm_surge' => WarningType::StormSurge,
            default => WarningType::Other,
        };
    }

    /** @return ?array<int, PollenReading> */
    protected function pollen(): ?array
    {
        $sensors = config('frame.weather.pollen');

        if ($sensors === []) {
            return null;
        }

        $readings = [];

        foreach ($sensors as $sensor) {
            try {
                $state = $this->state($sensor['entity'])['state'];
            } catch (HomeAssistantException $exception) {
                $this->problems[] = "Pollen: {$exception->getMessage()}";

                continue;
            }

            $readings[] = new PollenReading(Plant::from($sensor['plant']), match ($state) {
                'yellow' => PollenLevel::Low,
                'orange' => PollenLevel::Moderate,
                'red' => PollenLevel::High,
                'purple' => PollenLevel::VeryHigh,
                default => null,
            });
        }

        return $readings;
    }

    protected function localMoment(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, config('frame.schedule.timezone'))->setTimezone(config('frame.schedule.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    protected function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
