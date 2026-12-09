<?php

use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\Enums\ConfigFileSource;
use App\Device\SlotSchedule;
use App\Frame\DateCards\Decoration;
use Illuminate\Support\Facades\File;

$valid = <<<'YAML'
timezone: Europe/Amsterdam
schedule:
  first_hour: 6
  last_hour: 22
  interval_minutes: 30
battery:
  cutoff_mv: 3400
  plausible_min_mv: 2600
storage:
  keep_weeks: 2
YAML;

it('makes a valid file the active configuration', function () use ($valid) {
    writeConfigFile($valid);

    $status = app(ApplyConfigFileAction::class)->execute();

    expect($status->isValid())->toBeTrue()
        ->and($status->source)->toBe(ConfigFileSource::File)
        ->and(config('frame.schedule'))->toBe([
            'timezone' => 'Europe/Amsterdam',
            'first_hour' => 6,
            'last_hour' => 22,
            'interval_minutes' => 30,
        ])
        ->and(config('frame.battery'))->toBe(['cutoff_mv' => 3400, 'plausible_min_mv' => 2600])
        ->and(config('frame.storage.keep_weeks'))->toBe(2)
        ->and(app(SlotSchedule::class)->slotsOn(brussels('2026-12-04'))->count())->toBe(33);
});

it('keeps the built in default of every key the file leaves out', function () {
    writeConfigFile("schedule:\n  last_hour: 21\n");

    expect(app(ApplyConfigFileAction::class)->execute()->isValid())->toBeTrue()
        ->and(config('frame.schedule'))->toBe([
            'timezone' => 'Europe/Brussels',
            'first_hour' => 7,
            'last_hour' => 21,
            'interval_minutes' => 60,
        ])
        ->and(config('frame.battery.cutoff_mv'))->toBe(3300);
});

it('accepts an empty file', function () {
    writeConfigFile("# nothing yet\n");

    expect(app(ApplyConfigFileAction::class)->execute()->isValid())->toBeTrue()
        ->and(config('frame.schedule.first_hour'))->toBe(7);
});

it('accepts the example configuration', function () {
    writeConfigFile(File::get(resource_path('config.example.yaml')));

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toBe([]);
});

it('explains every broken rule with the key', function (string $yaml, string $error) {
    writeConfigFile($yaml);

    $status = app(ApplyConfigFileAction::class)->execute();

    expect($status->isValid())->toBeFalse()
        ->and($status->errors)->toContain($error);
})->with([
    'timezone' => ['timezone: Europe/Gent', 'timezone must be a timezone such as Europe/Brussels, not "Europe/Gent".'],
    'timezone as a number' => ['timezone: 5', 'timezone must be text.'],
    'first hour as text' => ["schedule:\n  first_hour: seven", 'schedule.first_hour must be a whole number, not "seven".'],
    'first hour as quoted number' => ["schedule:\n  first_hour: '7'", 'schedule.first_hour must be a whole number, not "7".'],
    'first hour as decimal' => ["schedule:\n  first_hour: 7.5", 'schedule.first_hour must be a whole number, not "7.5".'],
    'first hour out of range' => ["schedule:\n  first_hour: 24\n  last_hour: 23", 'schedule.first_hour must be between 0 and 23, not 24.'],
    'last hour out of range' => ["schedule:\n  last_hour: 25", 'schedule.last_hour must be between 0 and 23, not 25.'],
    'last hour before first hour' => ["schedule:\n  first_hour: 9\n  last_hour: 8", 'schedule.last_hour must be later than schedule.first_hour.'],
    'last hour equal to first hour' => ["schedule:\n  first_hour: 9\n  last_hour: 9", 'schedule.last_hour must be later than schedule.first_hour.'],
    'last hour before the default first hour' => ["schedule:\n  last_hour: 6", 'schedule.last_hour must be later than schedule.first_hour.'],
    'interval too short' => ["schedule:\n  interval_minutes: 1", 'schedule.interval_minutes must be between 5 and 1440, not 1.'],
    'interval too long' => ["schedule:\n  interval_minutes: 2000", 'schedule.interval_minutes must be between 5 and 1440, not 2000.'],
    'empty value' => ["schedule:\n  interval_minutes:", 'schedule.interval_minutes needs a value.'],
    'cutoff out of range' => ["battery:\n  cutoff_mv: 33", 'battery.cutoff_mv must be between 2500 and 4500, not 33.'],
    'plausible minimum above cutoff' => ["battery:\n  cutoff_mv: 3300\n  plausible_min_mv: 3400", 'battery.plausible_min_mv must be lower than battery.cutoff_mv.'],
    'plausible minimum out of range' => ["battery:\n  plausible_min_mv: 500", 'battery.plausible_min_mv must be between 1000 and 4500, not 500.'],
    'keep weeks zero' => ["storage:\n  keep_weeks: 0", 'storage.keep_weeks must be between 1 and 52, not 0.'],
]);

it('refuses unknown keys and suggests the key that was meant', function (string $yaml, string $error) {
    writeConfigFile($yaml);

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toBe([$error]);
})->with([
    'a typo in a group' => [
        "schedule:\n  frist_hour: 6",
        'Unknown key schedule.frist_hour. Known keys in schedule: first_hour, last_hour, interval_minutes. Did you mean first_hour?',
    ],
    'a typo at the top level' => [
        'timzone: Europe/Brussels',
        'Unknown key timzone. Known keys at the top level: timezone, schedule, battery, storage, calendars, event_rules, birthdays, wedding_day, date_cards. Did you mean timezone?',
    ],
    'a key of a later milestone' => [
        "widgets:\n  uv_from: 6",
        'Unknown key widgets. Known keys at the top level: timezone, schedule, battery, storage, calendars, event_rules, birthdays, wedding_day, date_cards.',
    ],
    'a group without keys' => [
        'schedule: 7',
        'schedule must hold keys: first_hour, last_hour, interval_minutes.',
    ],
    'a group as a list' => [
        "battery:\n  - 3300",
        'battery must hold keys: cutoff_mv, plausible_min_mv.',
    ],
]);

it('reports a file that is not YAML with its line', function () {
    writeConfigFile("timezone: Europe/Brussels\nschedule:\n  first_hour: [7\n");

    $errors = app(ApplyConfigFileAction::class)->execute()->errors;

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toStartWith('config.yaml is not valid YAML:')
        ->and($errors[0])->toContain('line');
});

it('refuses a file that is a list or a single value', function (string $yaml) {
    writeConfigFile($yaml);

    expect(app(ApplyConfigFileAction::class)->execute()->errors)
        ->toBe(['config.yaml must hold keys such as `timezone:` and `schedule:`, as in the example.']);
})->with(["- 7\n- 23", 'hello']);

it('keeps a copy of the last valid file and uses it while the file is broken', function () use ($valid) {
    $path = writeConfigFile($valid);

    app(ApplyConfigFileAction::class)->execute();

    expect(File::get(dirname($path).'/config.last-valid.yaml'))->toBe($valid);

    $this->travel(1)->hour();

    writeConfigFile("schedule:\n  first_hour: 9\n  last_hour: 8\n");

    config(['frame.schedule.first_hour' => 7]);

    $status = app(ApplyConfigFileAction::class)->execute();

    expect($status->isValid())->toBeFalse()
        ->and($status->source)->toBe(ConfigFileSource::LastValidCopy)
        ->and($status->lastValidAt)->not->toBeNull()
        ->and($status->errors)->toBe(['schedule.last_hour must be later than schedule.first_hour.'])
        ->and(config('frame.schedule.first_hour'))->toBe(6)
        ->and(config('frame.schedule.timezone'))->toBe('Europe/Amsterdam')
        ->and(File::get(dirname($path).'/config.last-valid.yaml'))->toBe($valid);

    writeConfigFile(str_replace('first_hour: 6', 'first_hour: 8', $valid));

    expect(app(ApplyConfigFileAction::class)->execute()->source)->toBe(ConfigFileSource::File)
        ->and(config('frame.schedule.first_hour'))->toBe(8)
        ->and(File::get(dirname($path).'/config.last-valid.yaml'))->toContain('first_hour: 8');
});

it('uses the built in defaults when there never was a valid file', function () {
    writeConfigFile("schedule:\n  first_hour: 30\n");

    $status = app(ApplyConfigFileAction::class)->execute();

    expect($status->source)->toBe(ConfigFileSource::Defaults)
        ->and($status->errors)->toBe(['schedule.first_hour must be between 0 and 23, not 30.'])
        ->and(config('frame.schedule.first_hour'))->toBe(7)
        ->and(is_file(config('frame.data_path').'/config.last-valid.yaml'))->toBeFalse();
});

it('returns to the built in defaults after a valid file turns broken without a usable copy', function () use ($valid) {
    $path = writeConfigFile($valid);

    $action = app(ApplyConfigFileAction::class);

    $action->execute();

    expect(config('frame.schedule.first_hour'))->toBe(6);

    File::put(dirname($path).'/config.last-valid.yaml', "schedule:\n  unknown: 1\n");
    writeConfigFile('timezone: Nowhere');

    expect($action->execute()->source)->toBe(ConfigFileSource::Defaults)
        ->and(config('frame.schedule.first_hour'))->toBe(7)
        ->and(config('frame.schedule.timezone'))->toBe('Europe/Brussels');
});

it('falls back when the file is missing and says how to create it', function () use ($valid) {
    $status = app(ApplyConfigFileAction::class)->execute();

    expect($status->source)->toBe(ConfigFileSource::Defaults)
        ->and($status->errors)->toBe(['There is no config.yaml in '.config('frame.data_path').'. Run `php artisan prepare-data-disk` to write the example.']);

    $path = writeConfigFile($valid);

    app(ApplyConfigFileAction::class)->execute();

    File::delete($path);

    expect(app(ApplyConfigFileAction::class)->execute()->source)->toBe(ConfigFileSource::LastValidCopy)
        ->and(config('frame.schedule.first_hour'))->toBe(6);
});

it('reports unknown keys and broken values together', function () {
    writeConfigFile("schedule:\n  frist_hour: 6\nstorage:\n  keep_weeks: 0\n");

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toBe([
        'Unknown key schedule.frist_hour. Known keys in schedule: first_hour, last_hour, interval_minutes. Did you mean first_hour?',
        'storage.keep_weeks must be between 1 and 52, not 0.',
    ]);
});

it('reads the calendars, the event rules and the birthdays', function () {
    writeConfigFile(<<<'YAML'
calendars:
  - entity: calendar.thuis
    label: Thuis
    colour: black
  - entity: calendar.oma_en_opa
    label: Oma en opa
    colour: yellow
event_rules:
  - match: '^PMD'
    hide: true
  - match: '^Ouderschapsverlof'
    name: Ouderschapsverlof
  - match: poets
    icon: broom
birthdays:
  - name: Oma
    date: 1950-01-20
  - name: Nonkel Jan
    date: 02-18
  - name: Schrikkel
    date: '02-29'
YAML);

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toBe([])
        ->and(config('frame.calendars'))->toBe([
            ['entity' => 'calendar.thuis', 'label' => 'Thuis', 'colour' => 'black'],
            ['entity' => 'calendar.oma_en_opa', 'label' => 'Oma en opa', 'colour' => 'yellow'],
        ])
        ->and(config('frame.event_rules'))->toBe([
            ['match' => '^PMD', 'hide' => true],
            ['match' => '^Ouderschapsverlof', 'name' => 'Ouderschapsverlof'],
            ['match' => 'poets', 'icon' => 'broom'],
        ])
        ->and(config('frame.birthdays'))->toBe([
            ['name' => 'Oma', 'date' => '1950-01-20'],
            ['name' => 'Nonkel Jan', 'date' => '02-18'],
            ['name' => 'Schrikkel', 'date' => '02-29'],
        ]);
});

it('accepts empty lists and keeps empty lists as the default', function () {
    writeConfigFile("calendars: []\n");

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toBe([])
        ->and(config('frame.calendars'))->toBe([])
        ->and(config('frame.event_rules'))->toBe([])
        ->and(config('frame.birthdays'))->toBe([]);
});

it('explains every broken list item with its position', function (string $yaml, string $error) {
    writeConfigFile($yaml);

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toContain($error);
})->with([
    'calendars without a list' => ['calendars:', 'calendars must be a list.'],
    'calendars as a group' => ["calendars:\n  thuis: calendar.thuis", 'calendars must be a list.'],
    'a calendar as a value' => ["calendars:\n  - calendar.thuis", 'Item 1 of calendars must hold keys: entity, label, colour.'],
    'a typo in a calendar' => [
        "calendars:\n  - entity: calendar.thuis\n    label: Thuis\n    color: black",
        'Unknown key color in item 1 of calendars. Known keys: entity, label, colour. Did you mean colour?',
    ],
    'a calendar without an entity' => ["calendars:\n  - label: Thuis\n    colour: black", 'entity of item 1 in calendars needs a value.'],
    'an entity that is not a calendar' => [
        "calendars:\n  - entity: sensor.thuis\n    label: Thuis\n    colour: black",
        'entity of item 1 in calendars must be a calendar entity id such as calendar.thuis, or a list of them, not "sensor.thuis".',
    ],
    'the same calendar twice' => [
        "calendars:\n  - entity: calendar.thuis\n    label: Thuis\n    colour: black\n  - entity: calendar.thuis\n    label: Ook thuis\n    colour: red",
        'The calendar entity calendar.thuis appears more than once in calendars.',
    ],
    'a colour the frame cannot draw' => [
        "calendars:\n  - entity: calendar.thuis\n    label: Thuis\n    colour: purple",
        'colour of item 1 in calendars must be one of black, blue, red, green, yellow, not "purple".',
    ],
    'a label as a number' => ["calendars:\n  - entity: calendar.thuis\n    label: 5\n    colour: black", 'label of item 1 in calendars must be text.'],
    'a broken regular expression' => [
        "event_rules:\n  - match: '(poets'\n    icon: broom",
        'match of item 1 in event_rules is not a valid regular expression (missing closing parenthesis at offset 6).',
    ],
    'a rule without a pattern' => ["event_rules:\n  - hide: true", 'match of item 1 in event_rules needs a value.'],
    'a rule that does nothing' => ["event_rules:\n  - match: poets", 'Item 1 of event_rules needs one of hide, name or icon.'],
    'a rule that does two things' => ["event_rules:\n  - match: poets\n    hide: true\n    icon: broom", 'Item 1 of event_rules can only do one thing: hide, name or icon.'],
    'a name and an icon' => ["event_rules:\n  - match: poets\n    name: Poets\n    icon: broom", 'Item 1 of event_rules can only do one thing: hide, name or icon.'],
    'hide false' => ["event_rules:\n  - match: poets\n    hide: false", 'hide of item 1 in event_rules can only be true. Leave it out to keep the event.'],
    'an icon the day cell cannot show' => [
        "event_rules:\n  - match: poets\n    icon: bezem",
        'icon of item 1 in event_rules must be one of broom, not "bezem".',
    ],
    'an empty short name' => ["event_rules:\n  - match: poets\n    name: ''", 'name of item 1 in event_rules needs a value.'],
    'a birthday without a name' => ["birthdays:\n  - date: 01-20", 'name of item 1 in birthdays needs a value.'],
    'a birthday in day month order' => [
        "birthdays:\n  - name: Oma\n    date: 20-01-1950",
        'date of item 1 in birthdays must be a date such as 1950-01-20, or 01-20 without the year.',
    ],
    'a birthday that does not exist' => ["birthdays:\n  - name: Oma\n    date: 02-30", 'date of item 1 in birthdays is not a real date: 02-30.'],
    'a typo in a rule' => [
        "event_rules:\n  - match: poets\n    icoon: broom",
        'Unknown key icoon in item 1 of event_rules. Known keys: match, hide, name, icon, calendar. Did you mean icon?',
    ],
]);

it('accepts a list of entities under one calendar and rules that name a calendar', function () {
    writeConfigFile(<<<'YAML'
calendars:
  - entity: calendar.thuis
    label: Thuis
    colour: black
  - entity:
      - calendar.kind
      - calendar.sportclub
    label: Kind
    colour: green
event_rules:
  - match: training
    calendar: calendar.sportclub
    name: Training
  - match: '^Verlof'
    calendar: Thuis
    hide: true
YAML);

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toBe([])
        ->and(config('frame.calendars.1.entity'))->toBe(['calendar.kind', 'calendar.sportclub'])
        ->and(config('frame.event_rules.0.calendar'))->toBe('calendar.sportclub');
});

it('explains broken entity lists and calendar names', function (string $yaml, string $error) {
    writeConfigFile($yaml);

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toContain($error);
})->with([
    'an empty list of entities' => [
        "calendars:\n  - entity: []\n    label: Kind\n    colour: green",
        'entity of item 1 in calendars needs a value.',
    ],
    'a list with something else' => [
        "calendars:\n  - entity:\n      - calendar.kind\n      - sensor.sport\n    label: Kind\n    colour: green",
        'entity of item 1 in calendars must be a calendar entity id such as calendar.thuis, or a list of them, not "sensor.sport".',
    ],
    'an entity in two items' => [
        "calendars:\n  - entity: calendar.kind\n    label: Kind\n    colour: green\n  - entity:\n      - calendar.sport\n      - calendar.kind\n    label: Sport\n    colour: red",
        'The calendar entity calendar.kind appears more than once in calendars.',
    ],
    'an entity twice in one list' => [
        "calendars:\n  - entity:\n      - calendar.kind\n      - calendar.kind\n    label: Kind\n    colour: green",
        'The calendar entity calendar.kind appears more than once in calendars.',
    ],
    'the same label twice' => [
        "calendars:\n  - entity: calendar.a\n    label: Kind\n    colour: green\n  - entity: calendar.b\n    label: Kind\n    colour: red",
        'label of item 2 in calendars "Kind" appears twice.',
    ],
    'a label that looks like an entity id' => [
        "calendars:\n  - entity: calendar.a\n    label: calendar.a\n    colour: green",
        'label of item 1 in calendars may not start with calendar., so it never looks like an entity id.',
    ],
    'a rule for an unknown entity' => [
        "calendars:\n  - entity: calendar.thuis\n    label: Thuis\n    colour: black\nevent_rules:\n  - match: x\n    calendar: calendar.weg\n    hide: true",
        'calendar of item 1 in event_rules names "calendar.weg", which is not an entity id or a label under calendars.',
    ],
    'a rule for an unknown label' => [
        "calendars:\n  - entity: calendar.thuis\n    label: Thuis\n    colour: black\nevent_rules:\n  - match: x\n    calendar: thuis\n    hide: true",
        'calendar of item 1 in event_rules names "thuis", which is not an entity id or a label under calendars.',
    ],
    'a rule for a calendar without calendars' => [
        "event_rules:\n  - match: x\n    calendar: Thuis\n    hide: true",
        'calendar of item 1 in event_rules names "Thuis", which is not an entity id or a label under calendars.',
    ],
]);

it('reads the family flag, the wedding day and the date card changes', function () {
    writeConfigFile(<<<'YAML'
birthdays:
  - name: Mama
    date: 1985-06-12
    family: true
  - name: Oma
    date: 1950-01-20
wedding_day: 2012-09-11
date_cards:
  off:
    - halloween
  moved:
    - card: ronde-van-vlaanderen
      date: 2028-04-03
    - card: carnaval
      date: 2028-02-29
  forced:
    - card: verjaardag-in-huis
      date: 2027-06-10
  weather:
    heavy_rain_mm: 25.5
YAML);

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toBe([])
        ->and(config('frame.birthdays.0.family'))->toBeTrue()
        ->and(config('frame.wedding_day'))->toBe('2012-09-11')
        ->and(config('frame.date_cards.off'))->toBe(['halloween'])
        ->and(config('frame.date_cards.moved.0'))->toBe(['card' => 'ronde-van-vlaanderen', 'date' => '2028-04-03'])
        ->and(config('frame.date_cards.forced.0'))->toBe(['card' => 'verjaardag-in-huis', 'date' => '2027-06-10'])
        ->and(config('frame.date_cards.weather.heavy_rain_mm'))->toBe(25.5)
        ->and(config('frame.date_cards.weather.rain_mm'))->toBe(10);
});

it('explains broken date card settings', function (string $yaml, string $error) {
    writeConfigFile($yaml);

    expect(app(ApplyConfigFileAction::class)->execute()->errors)->toContain($error);
})->with([
    'a family flag as text' => [
        "birthdays:\n  - name: Mama\n    date: 06-12\n    family: 'ja'",
        'family of item 1 in birthdays must be true or false, not "ja".',
    ],
    'a wedding day that does not exist' => ['wedding_day: 02-30', 'wedding_day is not a real date: 02-30.'],
    'an unknown card switched off' => [
        "date_cards:\n  off:\n    - haloween",
        'Item 1 of date_cards.off is not a date card that can be used here: "haloween". Known: '.implode(', ', array_map(fn ($decoration) => $decoration->value, Decoration::cases())).'. Did you mean halloween?',
    ],
    'a card that cannot move' => [
        "date_cards:\n  moved:\n    - card: pasen\n      date: 2028-04-16",
        'card of item 1 in date_cards.moved is not a date card that can be used here: "pasen". Known: ronde-van-vlaanderen, parijs-roubaix, carnaval.',
    ],
    'a moved race without a date' => [
        "date_cards:\n  moved:\n    - card: ronde-van-vlaanderen",
        'date of item 1 in date_cards.moved needs a value.',
    ],
    'a carnival range from before' => [
        "date_cards:\n  moved:\n    - card: carnaval\n      from: 2028-02-26\n      to: 2028-03-01",
        'Unknown key from in item 1 of date_cards.moved. Known keys: card, date.',
    ],
    'a date in day month order' => [
        "date_cards:\n  moved:\n    - card: ronde-van-vlaanderen\n      date: 09-04-2028",
        'date of item 1 in date_cards.moved must be a date such as 2027-04-04, not "09-04-2028".',
    ],
    'a race on a day its drawing was not made for' => [
        "date_cards:\n  moved:\n    - card: ronde-van-vlaanderen\n      date: 2024-03-31",
        'Item 1 of date_cards.moved: the drawing of ronde-van-vlaanderen is made for days 1 to 7 of april only, so it would cover the text on 31 March 2024.',
    ],
    'a race moved twice in one year' => [
        "date_cards:\n  moved:\n    - card: parijs-roubaix\n      date: 2028-04-09\n    - card: parijs-roubaix\n      date: 2028-04-10",
        'Item 2 of date_cards.moved moves parijs-roubaix in 2028 a second time.',
    ],
    'carnival in a month its drawing was not made for' => [
        "date_cards:\n  moved:\n    - card: carnaval\n      date: 2028-01-30",
        'Item 1 of date_cards.moved: the drawing of carnaval is made for februari or maart only, so it would cover the text on 30 January 2028.',
    ],
    'a forced card on a date its drawing was not made for' => [
        "date_cards:\n  forced:\n    - card: sinterklaas\n      date: 2027-12-28",
        'Item 1 of date_cards.forced: the drawing of sinterklaas is made for days 6 of december only, so it would cover the text on 28 December 2027.',
    ],
    'two forced cards on one date' => [
        "date_cards:\n  forced:\n    - card: verjaardag-in-huis\n      date: 2027-06-10\n    - card: trouwdag\n      date: 2027-06-10",
        'Item 2 of date_cards.forced forces a second card on 2027-06-10.',
    ],
    'rain thresholds out of order' => [
        "date_cards:\n  weather:\n    rain_mm: 30",
        'date_cards.weather.heavy_rain_mm must be more than date_cards.weather.rain_mm.',
    ],
    'a threshold as text' => [
        "date_cards:\n  weather:\n    hot_above_degrees: '25'",
        'date_cards.weather.hot_above_degrees must be a number, not "25".',
    ],
    'a typo in the weather thresholds' => [
        "date_cards:\n  weather:\n    hot_abve_degrees: 25",
        'Unknown key date_cards.weather.hot_abve_degrees. Known keys in date_cards.weather: frost_below_degrees, light_rain_mm, rain_mm, heavy_rain_mm, hot_above_degrees, autumn_wind_beaufort. Did you mean hot_above_degrees?',
    ],
]);
