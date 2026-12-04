<?php

use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\Enums\ConfigFileSource;
use App\Device\SlotSchedule;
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
        'Unknown key timzone. Known keys at the top level: timezone, schedule, battery, storage. Did you mean timezone?',
    ],
    'a key of a later milestone' => [
        "calendars:\n  - name: Familie",
        'Unknown key calendars. Known keys at the top level: timezone, schedule, battery, storage.',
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
