<?php

namespace App\DataDisk;

use App\DataDisk\Rules\AlbumLinks;
use App\DataDisk\Rules\BirthdayDate;
use App\DataDisk\Rules\CalendarEntities;
use App\DataDisk\Rules\DateCardNames;
use App\DataDisk\Rules\FittingDateCards;
use App\DataDisk\Rules\GarbageNames;
use App\DataDisk\Rules\KnownCalendar;
use App\DataDisk\Rules\KnownDateCard;
use App\DataDisk\Rules\RegularExpression;
use App\DataDisk\Rules\Texts;
use App\DataDisk\Rules\UniqueCalendarEntities;
use App\Frame\Data\Enums\CalendarColor;
use App\Frame\Data\Enums\PollenLevel;
use App\Frame\DateCards\Decoration;
use App\Weather\Enums\AirQualityScale;
use App\Weather\Enums\Plant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ConfigFileSchema
{
    /**
     * Every key `config.yaml` accepts, the configuration value it fills and its rules. Every
     * key is optional: a key that is left out keeps its built in default from config/frame.php.
     * A new key needs a line here, a default in config/frame.php and a line in
     * resources/config.example.yaml.
     *
     * A key with `items` is a list. Its value may be empty, and each item is a group with the
     * keys and rules of `items`. A key with the rule `nullable` may be left empty (`null`).
     *
     * @return array<string, array{config: string, rules: array<int, string|ValidationRule>, items?: array<string, array<int, string|ValidationRule>>}>
     */
    public function keys(): array
    {
        return [
            'timezone' => ['config' => 'frame.schedule.timezone', 'rules' => ['string', 'timezone:all']],
            'schedule.first_hour' => ['config' => 'frame.schedule.first_hour', 'rules' => ['integer:strict', 'between:0,23']],
            'schedule.last_hour' => ['config' => 'frame.schedule.last_hour', 'rules' => ['integer:strict', 'between:0,23', 'gt:schedule.first_hour']],
            'schedule.interval_minutes' => ['config' => 'frame.schedule.interval_minutes', 'rules' => ['integer:strict', 'between:5,1440']],
            'battery.cutoff_mv' => ['config' => 'frame.battery.cutoff_mv', 'rules' => ['integer:strict', 'between:2500,4500']],
            'battery.plausible_min_mv' => ['config' => 'frame.battery.plausible_min_mv', 'rules' => ['integer:strict', 'between:1000,4500', 'lt:battery.cutoff_mv']],
            'battery.widget_below_mv' => ['config' => 'frame.battery.widget_below_mv', 'rules' => ['integer:strict', 'between:2500,4500']],
            'battery.full_mv' => ['config' => 'frame.battery.full_mv', 'rules' => ['integer:strict', 'between:2500,4500', 'gt:battery.cutoff_mv']],
            'location.latitude' => ['config' => 'frame.location.latitude', 'rules' => ['numeric:strict', 'between:-90,90']],
            'location.longitude' => ['config' => 'frame.location.longitude', 'rules' => ['numeric:strict', 'between:-180,180']],
            'weather.entity' => ['config' => 'frame.weather.entity', 'rules' => ['nullable', 'string', 'regex:/^weather\.\w+$/']],
            'weather.rain_entity' => ['config' => 'frame.weather.rain_entity', 'rules' => ['nullable', 'string', 'regex:/^weather\.\w+$/']],
            'weather.warning_entity' => ['config' => 'frame.weather.warning_entity', 'rules' => ['nullable', 'string', 'regex:/^binary_sensor\.\w+$/']],
            'weather.uv_entity' => ['config' => 'frame.weather.uv_entity', 'rules' => ['nullable', 'string', 'regex:/^(weather|sensor)\.\w+$/']],
            'weather.pollen' => ['config' => 'frame.weather.pollen', 'rules' => ['array', 'list'], 'items' => [
                'plant' => ['bail', 'required', 'string', 'in:'.implode(',', array_column(Plant::cases(), 'value')), 'distinct'],
                'entity' => ['bail', 'required', 'string', 'regex:/^sensor\.\w+$/'],
            ]],
            'weather.air_quality_entity' => ['config' => 'frame.weather.air_quality_entity', 'rules' => ['nullable', 'string', 'regex:/^sensor\.\w+$/']],
            'weather.air_quality_scale' => ['config' => 'frame.weather.air_quality_scale', 'rules' => ['string', 'in:'.implode(',', array_column(AirQualityScale::cases(), 'value'))]],
            'weather.gust_entity' => ['config' => 'frame.weather.gust_entity', 'rules' => ['nullable', 'string', 'regex:/^(sensor|weather)\.\w+$/']],
            'weather.max_age_minutes' => ['config' => 'frame.weather.max_age_minutes', 'rules' => ['integer:strict', 'between:10,1440']],
            'widgets.wind.from_beaufort' => ['config' => 'frame.widgets.wind.from_beaufort', 'rules' => ['integer:strict', 'between:1,12']],
            'widgets.uv_index.from_index' => ['config' => 'frame.widgets.uv_index.from_index', 'rules' => ['integer:strict', 'between:1,15']],
            'widgets.air_quality.from_index' => ['config' => 'frame.widgets.air_quality.from_index', 'rules' => ['integer:strict', 'between:1,500']],
            'widgets.pollen.from_level' => ['config' => 'frame.widgets.pollen.from_level', 'rules' => ['string', 'in:'.implode(',', array_column(PollenLevel::cases(), 'value'))]],
            'widgets.tomorrow.from_hour' => ['config' => 'frame.widgets.tomorrow.from_hour', 'rules' => ['integer:strict', 'between:0,23']],
            'widgets.rain.minimum_mm_per_hour' => ['config' => 'frame.widgets.rain.minimum_mm_per_hour', 'rules' => ['numeric:strict', 'between:0.01,50']],
            'widgets.rain.bar_minutes' => ['config' => 'frame.widgets.rain.bar_minutes', 'rules' => ['integer:strict', 'in:10,15']],
            'groceries.entity' => ['config' => 'frame.groceries.entity', 'rules' => ['nullable', 'string', 'regex:/^todo\.\w+$/']],
            'groceries.minimum' => ['config' => 'frame.groceries.minimum', 'rules' => ['integer:strict', 'between:1,100']],
            'groceries.maximum' => ['config' => 'frame.groceries.maximum', 'rules' => ['integer:strict', 'between:1,100', 'gte:groceries.minimum']],
            'groceries.max_age_minutes' => ['config' => 'frame.groceries.max_age_minutes', 'rules' => ['integer:strict', 'between:10,1440']],
            'garbage.entity' => ['config' => 'frame.garbage.entity', 'rules' => ['nullable', 'string', 'regex:/^calendar\.\w+$/']],
            'garbage.days_before' => ['config' => 'frame.garbage.days_before', 'rules' => ['integer:strict', 'between:0,7']],
            'garbage.evening_from_hour' => ['config' => 'frame.garbage.evening_from_hour', 'rules' => ['integer:strict', 'between:0,23']],
            'garbage.ignore' => ['config' => 'frame.garbage.ignore', 'rules' => ['array', 'list', new Texts]],
            'garbage.names' => ['config' => 'frame.garbage.names', 'rules' => ['nullable', 'array', new GarbageNames]],
            'garbage.max_age_minutes' => ['config' => 'frame.garbage.max_age_minutes', 'rules' => ['integer:strict', 'between:60,10080']],
            'notifications.service' => ['config' => 'frame.notifications.service', 'rules' => ['nullable', 'string', 'regex:/^notify\.\w+$/']],
            'notifications.silent_after_minutes' => ['config' => 'frame.notifications.silent_after_minutes', 'rules' => ['integer:strict', 'between:30,1440']],
            'photos.albums' => ['config' => 'frame.photos.albums', 'rules' => ['nullable', 'array', 'list', new AlbumLinks]],
            'storage.keep_weeks' => ['config' => 'frame.storage.keep_weeks', 'rules' => ['integer:strict', 'between:1,52']],
            'calendars' => ['config' => 'frame.calendars', 'rules' => ['array', 'list', new UniqueCalendarEntities], 'items' => [
                'entity' => ['bail', 'required', new CalendarEntities],
                'label' => ['bail', 'required', 'string', 'max:40', 'not_regex:/^calendar\./', 'distinct'],
                'colour' => ['bail', 'required', 'string', 'in:'.implode(',', CalendarColor::inkNames())],
            ]],
            'event_rules' => ['config' => 'frame.event_rules', 'rules' => ['array', 'list'], 'items' => [
                'match' => ['bail', 'required', 'string', new RegularExpression],
                'hide' => ['bail', 'required_without_all:event_rules.*.name,event_rules.*.icon', 'prohibits:event_rules.*.name,event_rules.*.icon', 'boolean:strict', 'in:1'],
                'name' => ['bail', 'prohibits:event_rules.*.icon', 'string', 'filled', 'max:40'],
                'icon' => ['bail', 'string', 'in:broom'],
                'calendar' => ['bail', 'string', new KnownCalendar],
            ]],
            'birthdays' => ['config' => 'frame.birthdays', 'rules' => ['array', 'list'], 'items' => [
                'name' => ['bail', 'required', 'string', 'max:40'],
                'date' => ['bail', 'required', new BirthdayDate],
                'family' => ['bail', 'boolean:strict'],
            ]],
            'contacts.list' => ['config' => 'frame.contacts.list', 'rules' => ['nullable', 'string', 'max:100']],
            'contacts.family_list' => ['config' => 'frame.contacts.family_list', 'rules' => ['nullable', 'string', 'max:100', 'different:contacts.list']],
            'contacts.labels' => ['config' => 'frame.contacts.labels', 'rules' => ['array', 'list'], 'items' => [
                'contact' => ['bail', 'required', 'string', 'max:100', 'distinct:ignore_case'],
                'label' => ['bail', 'required', 'string', 'filled', 'max:40'],
            ]],
            'wedding_day' => ['config' => 'frame.wedding_day', 'rules' => ['nullable', new BirthdayDate]],
            'date_cards.off' => ['config' => 'frame.date_cards.off', 'rules' => ['array', 'list', new DateCardNames]],
            'date_cards.moved' => ['config' => 'frame.date_cards.moved', 'rules' => ['array', 'list', new FittingDateCards(moved: true)], 'items' => [
                'card' => ['bail', 'required', new KnownDateCard([Decoration::TourOfFlanders, Decoration::ParisRoubaix, Decoration::Carnival])],
                'date' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            ]],
            'date_cards.forced' => ['config' => 'frame.date_cards.forced', 'rules' => ['array', 'list', new FittingDateCards(moved: false)], 'items' => [
                'card' => ['bail', 'required', new KnownDateCard],
                'date' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            ]],
            'date_cards.weather.frost_below_degrees' => ['config' => 'frame.date_cards.weather.frost_below_degrees', 'rules' => ['numeric:strict', 'between:-30,10']],
            'date_cards.weather.light_rain_mm' => ['config' => 'frame.date_cards.weather.light_rain_mm', 'rules' => ['numeric:strict', 'between:0.1,200']],
            'date_cards.weather.rain_mm' => ['config' => 'frame.date_cards.weather.rain_mm', 'rules' => ['numeric:strict', 'between:0.1,200', 'gt:date_cards.weather.light_rain_mm']],
            'date_cards.weather.heavy_rain_mm' => ['config' => 'frame.date_cards.weather.heavy_rain_mm', 'rules' => ['numeric:strict', 'between:0.1,200', 'gt:date_cards.weather.rain_mm']],
            'date_cards.weather.hot_above_degrees' => ['config' => 'frame.date_cards.weather.hot_above_degrees', 'rules' => ['numeric:strict', 'between:15,45']],
            'date_cards.weather.autumn_wind_beaufort' => ['config' => 'frame.date_cards.weather.autumn_wind_beaufort', 'rules' => ['integer:strict', 'between:1,12']],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':attribute needs a value.',
            'string' => ':attribute must be text.',
            'integer' => ':attribute must be a whole number, not ":input".',
            'numeric' => ':attribute must be a number, not ":input".',
            'boolean' => ':attribute must be true or false, not ":input".',
            'date_format' => ':attribute must be a date such as 2027-04-04, not ":input".',
            'between' => ':attribute must be between :min and :max, not :input.',
            'timezone' => ':attribute must be a timezone such as Europe/Brussels, not ":input".',
            'array' => ':attribute must be a list.',
            'list' => ':attribute must be a list.',
            'max' => ['string' => ':attribute must be at most :max characters.'],
            'filled' => ':attribute needs a value.',
            'distinct' => ':attribute ":input" appears twice.',
            'calendars.*.label.not_regex' => ':attribute may not start with calendar., so it never looks like an entity id.',
            'in' => ':attribute must be one of :values, not ":input".',
            'event_rules.*.hide.boolean' => ':attribute can only be true. Leave it out to keep the event.',
            'event_rules.*.hide.in' => ':attribute can only be true. Leave it out to keep the event.',
            'event_rules.*.hide.required_without_all' => 'Item :position of event_rules needs one of hide, name or icon.',
            'event_rules.*.hide.prohibits' => 'Item :position of event_rules can only do one thing: hide, name or icon.',
            'event_rules.*.name.prohibits' => 'Item :position of event_rules can only do one thing: hide, name or icon.',
            'contacts.family_list.different' => 'contacts.family_list must be another list than contacts.list. Someone in the family list shows with the cake anyway.',
            'schedule.last_hour.gt' => 'schedule.last_hour must be later than schedule.first_hour.',
            'weather.entity.regex' => ':attribute must be a weather entity such as weather.thuis, not ":input".',
            'weather.rain_entity.regex' => ':attribute must be a weather entity of the irm_kmi integration, such as weather.thuis, not ":input".',
            'weather.warning_entity.regex' => ':attribute must be a binary sensor such as binary_sensor.thuis_waarschuwing, not ":input".',
            'weather.uv_entity.regex' => ':attribute must be a weather entity or a sensor, not ":input".',
            'weather.air_quality_entity.regex' => ':attribute must be a sensor such as sensor.thuis_luchtkwaliteitsindex, not ":input".',
            'weather.gust_entity.regex' => ':attribute must be a sensor such as sensor.thuis_windvlaagsnelheid, or a weather entity, not ":input".',
            'weather.pollen.*.entity.regex' => ':attribute must be a sensor such as sensor.thuis_graspollen, not ":input".',
            'groceries.entity.regex' => ':attribute must be a to-do entity such as todo.boodschappen, not ":input".',
            'groceries.maximum.gte' => 'groceries.maximum must be at least groceries.minimum.',
            'garbage.entity.regex' => ':attribute must be a calendar entity such as calendar.afval, not ":input".',
            'notifications.service.regex' => ':attribute must be a notify service such as notify.mobile_app_telefoon, not ":input". `php artisan inspect-home-assistant-household` lists them.',
            'battery.full_mv.gt' => 'battery.full_mv must be higher than battery.cutoff_mv.',
            'battery.plausible_min_mv.lt' => 'battery.plausible_min_mv must be lower than battery.cutoff_mv.',
            'date_cards.weather.rain_mm.gt' => 'date_cards.weather.rain_mm must be more than date_cards.weather.light_rain_mm.',
            'date_cards.weather.heavy_rain_mm.gt' => 'date_cards.weather.heavy_rain_mm must be more than date_cards.weather.rain_mm.',
        ];
    }

    /**
     * A typo must not be ignored silently, so every key the schema does not know is an error.
     *
     * @param  array<mixed>  $data
     * @return array<int, string>
     */
    public function unknownKeyErrors(array $data, string $group = ''): array
    {
        $errors = [];

        foreach ($data as $key => $value) {
            $path = $group === '' ? (string) $key : "{$group}.{$key}";

            if (array_key_exists($path, $this->keys())) {
                $errors = [...$errors, ...$this->unknownItemKeyErrors($path, $value)];

                continue;
            }

            if (! in_array($path, $this->groups(), true)) {
                $errors[] = $this->unknownKeyError($path, $group);

                continue;
            }

            if (! is_array($value) || ($value !== [] && array_is_list($value))) {
                $errors[] = "{$path} must hold keys: ".$this->knownKeys($path)->implode(', ').'.';

                continue;
            }

            $errors = [...$errors, ...$this->unknownKeyErrors($value, $path)];
        }

        return $errors;
    }

    /** @return array<int, string> */
    protected function unknownItemKeyErrors(string $path, mixed $value): array
    {
        $fields = array_keys($this->keys()[$path]['items'] ?? []);

        if ($fields === [] || ! is_array($value) || ! array_is_list($value)) {
            return [];
        }

        $known = implode(', ', $fields);

        return collect($value)
            ->flatMap(function (mixed $item, int $index) use ($path, $fields, $known) {
                $position = $index + 1;

                if (! is_array($item) || ($item !== [] && array_is_list($item))) {
                    return ["Item {$position} of {$path} must hold keys: {$known}."];
                }

                return collect(array_keys($item))
                    ->reject(fn (mixed $key) => in_array($key, $fields, true))
                    ->map(fn (mixed $key) => $this->withSuggestion(
                        "Unknown key {$key} in item {$position} of {$path}. Known keys: {$known}.",
                        (string) $key,
                        collect($fields),
                    ));
            })
            ->values()
            ->all();
    }

    /**
     * The name a message uses for a key of a list item, such as "colour of item 2 in calendars".
     *
     * @return array<string, string>
     */
    public function itemAttributes(): array
    {
        return collect($this->keys())
            ->filter(fn (array $key) => isset($key['items']))
            ->flatMap(fn (array $key, string $path) => collect($key['items'])
                ->keys()
                ->mapWithKeys(fn (string $field) => ["{$path}.*.{$field}" => "{$field} of item :position in {$path}"]))
            ->all();
    }

    /** @param Collection<int, string> $known */
    protected function withSuggestion(string $message, string $key, Collection $known): string
    {
        $suggestion = $known
            ->sortBy(fn (string $candidate) => levenshtein($key, $candidate))
            ->first(fn (string $candidate) => levenshtein($key, $candidate) <= 3);

        return $suggestion === null ? $message : "{$message} Did you mean {$suggestion}?";
    }

    protected function unknownKeyError(string $path, string $group): string
    {
        $known = $this->knownKeys($group);

        $where = $group === '' ? 'at the top level' : "in {$group}";

        return $this->withSuggestion("Unknown key {$path}. Known keys {$where}: {$known->implode(', ')}.", Str::afterLast($path, '.'), $known);
    }

    /**
     * Every group that holds keys, also a group that only holds other groups (`widgets` holds
     * `widgets.wind`).
     *
     * @return array<int, string>
     */
    protected function groups(): array
    {
        return collect($this->keys())
            ->keys()
            ->flatMap(function (string $key) {
                $parts = explode('.', $key);

                return collect(range(1, count($parts) - 1))->map(fn (int $length) => implode('.', array_slice($parts, 0, $length)));
            })
            ->unique()
            ->values()
            ->all();
    }

    /** @return Collection<int, string> */
    protected function knownKeys(string $group): Collection
    {
        $prefix = $group === '' ? '' : "{$group}.";

        return collect($this->keys())
            ->keys()
            ->filter(fn (string $key) => str_starts_with($key, $prefix))
            ->map(fn (string $key) => Str::before(Str::after($key, $prefix), '.'))
            ->unique()
            ->values();
    }
}
