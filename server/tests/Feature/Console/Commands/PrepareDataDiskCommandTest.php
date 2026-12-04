<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->data = config('frame.data_path');

    config([
        'filesystems.disks.frames.root' => "{$this->data}/frames",
        'database.connections.sqlite.database' => "{$this->data}/database.sqlite",
    ]);

    DB::purge('sqlite');
});

afterEach(function () {
    DB::purge('sqlite');
});

it('creates the folders, the database, the tables and the example config', function () {
    $this->artisan('prepare-data-disk')
        ->expectsOutputToContain("Preparing the data disk in {$this->data}...")
        ->expectsOutputToContain("Created folder {$this->data}.")
        ->expectsOutputToContain("Created folder {$this->data}/photos.")
        ->expectsOutputToContain("Created folder {$this->data}/frames.")
        ->expectsOutputToContain("Created database {$this->data}/database.sqlite.")
        ->expectsOutputToContain("Wrote the example configuration to {$this->data}/config.yaml.")
        ->expectsOutputToContain('config.yaml is valid. The data disk is ready.')
        ->assertSuccessful();

    expect(is_dir("{$this->data}/photos"))->toBeTrue()
        ->and(is_dir("{$this->data}/frames"))->toBeTrue()
        ->and(File::get("{$this->data}/config.yaml"))->toBe(File::get(resource_path('config.example.yaml')))
        ->and(Schema::hasTable('device_requests'))->toBeTrue();
});

it('changes nothing that exists when it runs again', function () {
    $this->artisan('prepare-data-disk')->assertSuccessful();

    File::put("{$this->data}/config.yaml", "schedule:\n  last_hour: 22\n");
    DB::table('device_requests')->insert(['requested_at' => now(), 'status' => 200, 'sleep_seconds' => 3600]);

    $this->artisan('prepare-data-disk')
        ->expectsOutputToContain("Folder {$this->data}/photos exists.")
        ->expectsOutputToContain("Database {$this->data}/database.sqlite exists.")
        ->expectsOutputToContain("{$this->data}/config.yaml exists, left as it is.")
        ->doesntExpectOutputToContain('Created')
        ->assertSuccessful();

    expect(File::get("{$this->data}/config.yaml"))->toBe("schedule:\n  last_hour: 22\n")
        ->and(DB::table('device_requests')->count())->toBe(1);
});

it('reports a broken config.yaml but succeeds, so the server still starts', function () {
    writeConfigFile("schedule:\n  frist_hour: 6\n");

    $this->artisan('prepare-data-disk')
        ->expectsOutputToContain('config.yaml has errors:')
        ->expectsOutputToContain('Unknown key schedule.frist_hour.')
        ->expectsOutputToContain('The server uses the built in defaults until the file is fixed.')
        ->assertSuccessful();
});

it('skips the database file for a database that is not a SQLite file', function () {
    config(['database.connections.sqlite.database' => ':memory:']);

    $this->artisan('prepare-data-disk')
        ->expectsOutputToContain('The database is not a SQLite file, nothing to create.')
        ->assertSuccessful();
});

it('ships the example config of deploy/ unchanged', function () {
    expect(File::get(base_path('../deploy/config.example.yaml')))->toBe(File::get(resource_path('config.example.yaml')));
});
