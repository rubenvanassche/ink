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

it('creates the folders, the database, the tables and the example config, and changes nothing the next time', function () {
    $this->artisan('prepare-data-disk')
        ->expectsOutputToContain("Wrote the example configuration to {$this->data}/config.yaml.")
        ->expectsOutputToContain('config.yaml is valid. The data disk is ready.')
        ->assertSuccessful();

    expect(is_dir("{$this->data}/photos"))->toBeTrue()
        ->and(is_dir("{$this->data}/frames"))->toBeTrue()
        ->and(is_file("{$this->data}/database.sqlite"))->toBeTrue()
        ->and(File::get("{$this->data}/config.yaml"))->toBe(File::get(resource_path('config.example.yaml')))
        ->and(Schema::hasTable('device_requests'))->toBeTrue();

    File::put("{$this->data}/config.yaml", "schedule:\n  last_hour: 22\n");

    $this->artisan('prepare-data-disk')->doesntExpectOutputToContain('Wrote')->assertSuccessful();

    expect(File::get("{$this->data}/config.yaml"))->toBe("schedule:\n  last_hour: 22\n");
});

it('reports a broken config.yaml but succeeds, so the server still starts', function () {
    File::ensureDirectoryExists($this->data);
    File::put("{$this->data}/config.yaml", "schedule:\n  first_hour: 25\n");

    $this->artisan('prepare-data-disk')
        ->expectsOutputToContain('The server uses the built in defaults until config.yaml is fixed.')
        ->assertSuccessful();
});
