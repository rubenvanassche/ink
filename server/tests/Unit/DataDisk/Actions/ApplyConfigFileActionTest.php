<?php

use App\DataDisk\Actions\ApplyConfigFileAction;
use App\Device\SlotSchedule;
use Illuminate\Support\Facades\File;

$valid = <<<'YAML'
timezone: Europe/Amsterdam
schedule:
  first_hour: 6
  last_hour: 22
  interval_minutes: 30
YAML;

function lastValidCopy(): string
{
    return config('frame.data_path').'/config.last-valid.yaml';
}

it('makes a valid file the active configuration and keeps the default of every key it leaves out', function () use ($valid) {
    $configFile = writeConfigFile($valid);

    expect($configFile->isValid())->toBeTrue()
        ->and($configFile->warnings)->toBe([])
        ->and(config('frame.schedule'))->toBe([
            'timezone' => 'Europe/Amsterdam',
            'first_hour' => 6,
            'last_hour' => 22,
            'interval_minutes' => 30,
        ])
        ->and(config('frame.location.latitude'))->toBe(50.8467)
        ->and(app(SlotSchedule::class)->slotsOn(brussels('2026-12-04'))->count())->toBe(33);
});

it('accepts the example configuration and an empty file', function () {
    expect(writeConfigFile(File::get(resource_path('config.example.yaml'))))->errors->toBe([])->warnings->toBe([])
        ->and(writeConfigFile("# nothing yet\n"))->errors->toBe([])->warnings->toBe([]);
});

it('reads the lists and dates as the file holds them', function () {
    writeConfigFile(<<<'YAML'
calendars:
  - entity: [calendar.kind, calendar.sportclub]
    label: Kind
    colour: green
event_rules:
  - match: '^Training'
    calendar: Kind
    name: Training
birthdays:
  - name: Oma
    date: 1950-01-20
wedding_day: 09-11
date_cards:
  off: [halloween]
YAML);

    expect(config('frame.calendars'))->toBe([['entity' => ['calendar.kind', 'calendar.sportclub'], 'label' => 'Kind', 'colour' => 'green']])
        ->and(config('frame.event_rules.0.name'))->toBe('Training')
        ->and(config('frame.birthdays.0.date'))->toBe('1950-01-20')
        ->and(config('frame.wedding_day'))->toBe('09-11')
        ->and(config('frame.date_cards.off'))->toBe(['halloween']);
});

it('refuses a value that breaks a rule and names the key', function (string $yaml, string $key) {
    $errors = writeConfigFile($yaml)->errors;

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toContain($key);
})->with([
    'a number out of range' => ["schedule:\n  interval_minutes: 2\n", 'schedule.interval_minutes'],
    'a number in quotes' => ["schedule:\n  first_hour: '7'\n", 'schedule.first_hour'],
    'a comparison of two keys' => ["schedule:\n  first_hour: 9\n  last_hour: 8\n", 'schedule.last_hour'],
    'an unknown timezone' => ["timezone: Nowhere\n", 'timezone'],
    'an entity of the wrong domain' => ["weather:\n  entity: sensor.thuis\n", 'weather.entity'],
    'an unknown value of an enum' => ["date_cards:\n  off: [kerstmis]\n", 'date_cards.off.1'],
    'a missing key in a list item' => ["calendars:\n  - entity: calendar.thuis\n    label: Thuis\n", 'calendars.1.colour'],
    'a calendar that is not an entity id' => ["calendars:\n  - entity: thuis\n    label: Thuis\n    colour: black\n", 'calendars.1.entity'],
    'a broken regular expression' => ["event_rules:\n  - match: '(unclosed'\n    hide: true\n", 'event_rules.1.match'],
    'a date that is not a date' => ["birthdays:\n  - name: Oma\n    date: 13-45\n", 'birthdays.1.date'],
    'a link that is not a shared album' => ["photos:\n  albums:\n    - https://example.com/album\n", 'photos.albums.1'],
]);

it('refuses a file that is not YAML or holds no keys', function (string $yaml) {
    expect(writeConfigFile($yaml)->errors)->toHaveCount(1);
})->with(["schedule:\n  first_hour: [7\n", "- 7\n- 23", 'hello']);

it('ignores a key it does not know and warns about it', function () {
    $configFile = writeConfigFile("schedule:\n  first_hour: 6\nbattery:\n  cutoff_mv: 3300\n  plausible_min_mv: 2500\nstorage:\n  keep_weeks: 4\n");

    expect($configFile->isValid())->toBeTrue()
        ->and(config('frame.schedule.first_hour'))->toBe(6)
        ->and($configFile->warnings)->toHaveCount(3)
        ->and(implode(' ', $configFile->warnings))->toContain('battery.cutoff_mv', 'battery.plausible_min_mv', 'storage.keep_weeks');
});

it('keeps a copy of the last valid file and uses it while the file is broken', function () use ($valid) {
    writeConfigFile($valid);

    expect(File::get(lastValidCopy()))->toBe($valid);

    $configFile = writeConfigFile("schedule:\n  first_hour: 30\n");

    expect($configFile->isValid())->toBeFalse()
        ->and($configFile->lastValidAt)->not->toBeNull()
        ->and($configFile->values)->toBe(['timezone' => 'Europe/Amsterdam', 'schedule.first_hour' => 6, 'schedule.last_hour' => 22, 'schedule.interval_minutes' => 30])
        ->and(config('frame.schedule.first_hour'))->toBe(6)
        ->and(File::get(lastValidCopy()))->toBe($valid);

    File::delete($configFile->path);

    expect(app(ApplyConfigFileAction::class)->execute())
        ->errors->toHaveCount(1)
        ->lastValidAt->not->toBeNull();
});

it('uses the built in defaults when there is no usable valid copy', function () use ($valid) {
    writeConfigFile($valid);

    File::put(lastValidCopy(), "schedule:\n  first_hour: 30\n");

    $configFile = writeConfigFile('timezone: Nowhere');

    expect($configFile->lastValidAt)->toBeNull()
        ->and($configFile->values)->toBe([])
        ->and(config('frame.schedule.first_hour'))->toBe(7)
        ->and(config('frame.schedule.timezone'))->toBe('Europe/Brussels');
});
