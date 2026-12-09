<?php

namespace App\DataDisk\Actions;

use App\Calendar\EventRule;
use App\DataDisk\ConfigFile;
use App\Frame\Data\Enums\CalendarColor;
use App\Frame\Data\Enums\PollenLevel;
use App\Frame\DateCards\Decoration;
use App\Weather\Enums\AirQualityScale;
use App\Weather\Enums\Plant;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/*
 * Makes config.yaml the active configuration. A valid file is copied next to it; while the file
 * has errors, that copy applies.
 */
class ApplyConfigFileAction
{
    /** @var array<string, mixed> */
    protected array $defaults;

    public function __construct()
    {
        $this->defaults = collect($this->keys())
            ->mapWithKeys(fn (string $key) => [$key => config($this->configKey($key))])
            ->all();
    }

    public function execute(): ConfigFile
    {
        $path = config('frame.data_path').'/config.yaml';
        $copy = config('frame.data_path').'/config.last-valid.yaml';

        if (! is_file($path)) {
            return $this->fallBack($path, $copy, ['There is no config.yaml. Run `php artisan prepare-data-disk` to write the example.'], []);
        }

        $contents = File::get($path);

        [$values, $errors, $warnings] = $this->read($contents);

        if ($errors !== []) {
            return $this->fallBack($path, $copy, $errors, $warnings);
        }

        if (! is_file($copy) || File::get($copy) !== $contents) {
            File::replace($copy, $contents);
        }

        $this->apply($values);

        return new ConfigFile($path, warnings: $warnings);
    }

    /**
     * Every key config.yaml accepts, with its rules. A key without `*` fills the configuration
     * value `frame.<key>`, except `timezone`.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $annualDate = 'regex:/^(\d{4}-)?(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/';

        return [
            'timezone' => ['string', 'timezone:all'],
            'schedule.first_hour' => ['integer:strict', 'between:0,23'],
            'schedule.last_hour' => ['integer:strict', 'between:0,23', 'gt:schedule.first_hour'],
            'schedule.interval_minutes' => ['integer:strict', 'between:5,1440'],
            'location.latitude' => ['numeric:strict', 'between:-90,90'],
            'location.longitude' => ['numeric:strict', 'between:-180,180'],
            'weather.entity' => ['nullable', 'string', 'regex:/^weather\.\w+$/'],
            'weather.rain_entity' => ['nullable', 'string', 'regex:/^weather\.\w+$/'],
            'weather.warning_entity' => ['nullable', 'string', 'regex:/^binary_sensor\.\w+$/'],
            'weather.uv_entity' => ['nullable', 'string', 'regex:/^(weather|sensor)\.\w+$/'],
            'weather.pollen' => ['array', 'list'],
            'weather.pollen.*.plant' => ['required', Rule::enum(Plant::class), 'distinct'],
            'weather.pollen.*.entity' => ['required', 'string', 'regex:/^sensor\.\w+$/'],
            'weather.air_quality_entity' => ['nullable', 'string', 'regex:/^sensor\.\w+$/'],
            'weather.air_quality_scale' => ['string', Rule::enum(AirQualityScale::class)],
            'weather.gust_entity' => ['nullable', 'string', 'regex:/^(sensor|weather)\.\w+$/'],
            'weather.max_age_minutes' => ['integer:strict', 'between:10,1440'],
            'widgets.wind.from_beaufort' => ['integer:strict', 'between:1,12'],
            'widgets.uv_index.from_index' => ['integer:strict', 'between:1,15'],
            'widgets.air_quality.from_index' => ['integer:strict', 'between:1,500'],
            'widgets.pollen.from_level' => ['string', Rule::enum(PollenLevel::class)],
            'widgets.tomorrow.from_hour' => ['integer:strict', 'between:0,23'],
            'widgets.rain.minimum_mm_per_hour' => ['numeric:strict', 'between:0.01,50'],
            'widgets.rain.bar_minutes' => ['integer:strict', 'in:10,15'],
            'groceries.entity' => ['nullable', 'string', 'regex:/^todo\.\w+$/'],
            'groceries.minimum' => ['integer:strict', 'between:1,100'],
            'groceries.maximum' => ['integer:strict', 'between:1,100', 'gte:groceries.minimum'],
            'groceries.max_age_minutes' => ['integer:strict', 'between:10,1440'],
            'garbage.entity' => ['nullable', 'string', 'regex:/^calendar\.\w+$/'],
            'garbage.days_before' => ['integer:strict', 'between:0,7'],
            'garbage.evening_from_hour' => ['integer:strict', 'between:0,23'],
            'garbage.ignore' => ['array', 'list'],
            'garbage.ignore.*' => ['string'],
            'garbage.names' => ['nullable', 'array'],
            'garbage.names.*' => ['string', 'max:40'],
            'garbage.max_age_minutes' => ['integer:strict', 'between:60,10080'],
            'photos.albums' => ['nullable', 'array', 'list'],
            'photos.albums.*' => ['string', 'regex:~^https://photos\.icloud\.com/shared/album/[A-Za-z0-9_-]{10,64}/?$~'],
            'calendars' => ['array', 'list'],
            'calendars.*.entity' => ['required', $this->calendarEntities(...)],
            'calendars.*.label' => ['required', 'string', 'max:40', 'not_regex:/^calendar\./', 'distinct'],
            'calendars.*.colour' => ['required', Rule::in(CalendarColor::inkNames())],
            'event_rules' => ['array', 'list'],
            'event_rules.*.match' => ['required', 'string', $this->regularExpression(...)],
            'event_rules.*.hide' => ['required_without_all:event_rules.*.name,event_rules.*.icon', 'prohibits:event_rules.*.name,event_rules.*.icon', 'boolean:strict', 'in:1'],
            'event_rules.*.name' => ['prohibits:event_rules.*.icon', 'string', 'filled', 'max:40'],
            'event_rules.*.icon' => ['string', 'in:broom'],
            'event_rules.*.calendar' => ['string'],
            'birthdays' => ['array', 'list'],
            'birthdays.*.name' => ['required', 'string', 'max:40'],
            'birthdays.*.date' => ['required', 'string', $annualDate],
            'birthdays.*.family' => ['boolean:strict'],
            'contacts.list' => ['nullable', 'string', 'max:100'],
            'contacts.family_list' => ['nullable', 'string', 'max:100', 'different:contacts.list'],
            'contacts.labels' => ['array', 'list'],
            'contacts.labels.*.contact' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'contacts.labels.*.label' => ['required', 'string', 'filled', 'max:40'],
            'wedding_day' => ['nullable', 'string', $annualDate],
            'date_cards.off' => ['array', 'list'],
            'date_cards.off.*' => [Rule::enum(Decoration::class)],
            'date_cards.moved' => ['array', 'list'],
            'date_cards.moved.*.card' => ['required', Rule::in([Decoration::TourOfFlanders->value, Decoration::ParisRoubaix->value, Decoration::Carnival->value])],
            'date_cards.moved.*.date' => ['required', 'string', 'date_format:Y-m-d'],
            'date_cards.forced' => ['array', 'list'],
            'date_cards.forced.*.card' => ['required', Rule::enum(Decoration::class)],
            'date_cards.forced.*.date' => ['required', 'string', 'date_format:Y-m-d'],
            'date_cards.weather.frost_below_degrees' => ['numeric:strict', 'between:-30,10'],
            'date_cards.weather.light_rain_mm' => ['numeric:strict', 'between:0.1,200'],
            'date_cards.weather.rain_mm' => ['numeric:strict', 'between:0.1,200', 'gt:date_cards.weather.light_rain_mm'],
            'date_cards.weather.heavy_rain_mm' => ['numeric:strict', 'between:0.1,200', 'gt:date_cards.weather.rain_mm'],
            'date_cards.weather.hot_above_degrees' => ['numeric:strict', 'between:15,45'],
            'date_cards.weather.autumn_wind_beaufort' => ['integer:strict', 'between:1,12'],
        ];
    }

    /**
     * @param  array<int, string>  $errors
     * @param  array<int, string>  $warnings
     */
    protected function fallBack(string $path, string $copy, array $errors, array $warnings): ConfigFile
    {
        $lastValid = is_file($copy) ? $this->read(File::get($copy)) : null;

        if ($lastValid === null || $lastValid[1] !== []) {
            $this->apply($this->defaults);

            return new ConfigFile($path, $errors, $warnings);
        }

        $this->apply($lastValid[0]);

        return new ConfigFile($path, $errors, $warnings, CarbonImmutable::createFromTimestamp(filemtime($copy)));
    }

    /** @return array{array<string, mixed>, array<int, string>, array<int, string>} values, errors and warnings */
    protected function read(string $contents): array
    {
        try {
            $data = Yaml::parse($contents, Yaml::PARSE_DATETIME) ?? [];
        } catch (ParseException $exception) {
            return [[], ["config.yaml is not valid YAML: {$exception->getMessage()}"], []];
        }

        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            return [[], ['config.yaml must hold keys such as `timezone:` and `schedule:`, as in the example.'], []];
        }

        $data = $this->datesAsText($data);

        $values = collect($this->defaults)
            ->map(fn (mixed $default, string $key) => Arr::has($data, $key) ? Arr::get($data, $key) : $default)
            ->all();

        $rules = $this->rules();
        $names = collect($rules)->keys()->mapWithKeys(fn (string $key) => [$key => str_replace('*', ':position', $key)])->all();

        $errors = Validator::make(Arr::undot($values), $rules, attributes: $names)->errors()->all();

        return [$values, $errors, $this->unknownKeyWarnings($data)];
    }

    /**
     * @param  array<mixed>  $data
     * @return array<int, string>
     */
    protected function unknownKeyWarnings(array $data): array
    {
        $keys = $this->keys();

        return collect(Arr::dot($data))
            ->keys()
            ->reject(fn (string $path) => collect($keys)->contains(fn (string $key) => $path === $key || str_starts_with($path, "{$key}.") || str_starts_with($key, "{$path}.")))
            ->map(fn (string $path) => "{$path} is not a key of config.yaml and is ignored.")
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    protected function keys(): array
    {
        return collect($this->rules())->keys()->reject(fn (string $key) => str_contains($key, '*'))->values()->all();
    }

    protected function configKey(string $key): string
    {
        return $key === 'timezone' ? 'frame.schedule.timezone' : "frame.{$key}";
    }

    /** @param array<string, mixed> $values */
    protected function apply(array $values): void
    {
        config(collect($values)->mapWithKeys(fn (mixed $value, string $key) => [$this->configKey($key) => $value])->all());
    }

    /**
     * YAML reads an unquoted date such as a birth date as a date, not as the text in the file.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    protected function datesAsText(array $data): array
    {
        return array_map(fn (mixed $value) => match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_array($value) => $this->datesAsText($value),
            default => $value,
        }, $data);
    }

    /*
     * A calendar names one entity id or a list of them. Anything else would break the render.
     */
    protected function calendarEntities(string $attribute, mixed $value, Closure $fail): void
    {
        $entities = is_array($value) ? $value : [$value];

        if ($entities !== [] && collect($entities)->every(fn (mixed $entity) => is_string($entity) && preg_match('/^calendar\.\w+$/', $entity) === 1)) {
            return;
        }

        $fail(':attribute must be a calendar entity id such as calendar.thuis, or a list of them.');
    }

    /*
     * A broken pattern would make every render fail.
     */
    protected function regularExpression(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $error = EventRule::compileError($value);

        if ($error === null) {
            return;
        }

        $fail(":attribute is not a valid regular expression ({$error}).");
    }
}
