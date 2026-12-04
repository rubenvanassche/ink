<?php

use App\Models\DeviceRequest;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->travelTo(brussels('2026-12-04 03:30'));

    Storage::disk('frames')->put('device/2026-11-05/1500/frame.bin', 'frame');
    Storage::disk('frames')->put('device/2026-11-06/0700/frame.bin', 'frame');
    Storage::disk('frames')->put('device/2026-12-04/0700/frame.bin', 'frame');

    DeviceRequest::factory()->create(['requested_at' => brussels('2026-11-05 15:00')->utc()]);
    DeviceRequest::factory()->create(['requested_at' => brussels('2026-12-04 07:00')->utc()]);
});

it('deletes device data older than four weeks and says what it deleted', function () {
    $this->artisan('prune-data-disk')
        ->expectsOutputToContain('Pruning device data from before 2026-11-06 00:00 (4 weeks)...')
        ->expectsOutputToContain('Deleted frames/device/2026-11-05')
        ->expectsOutputToContain('Deleted 1 device frame folder, 0 unused dithered photos and 1 device log row.')
        ->doesntExpectOutputToContain('frames/device/2026-11-06')
        ->assertSuccessful();

    expect(Storage::disk('frames')->directories('device'))->toEqualCanonicalizing(['device/2026-11-06', 'device/2026-12-04'])
        ->and(DeviceRequest::count())->toBe(1);
});

it('keeps the number of weeks the configuration asks for', function () {
    config(['frame.storage.keep_weeks' => 1]);

    $this->artisan('prune-data-disk')
        ->expectsOutputToContain('Pruning device data from before 2026-11-27 00:00 (1 week)...')
        ->expectsOutputToContain('Deleted 2 device frame folders')
        ->assertSuccessful();

    expect(Storage::disk('frames')->directories('device'))->toBe(['device/2026-12-04']);
});

it('lists what it would delete in a dry run and deletes nothing', function () {
    $this->artisan('prune-data-disk', ['--dry-run' => true])
        ->expectsOutputToContain('Dry run: nothing is deleted.')
        ->expectsOutputToContain('Would delete frames/device/2026-11-05')
        ->expectsOutputToContain('Would delete 1 device frame folder, 0 unused dithered photos and 1 device log row.')
        ->assertSuccessful();

    expect(Storage::disk('frames')->directories('device'))->toHaveCount(3)
        ->and(DeviceRequest::count())->toBe(2);
});

it('runs every night at 03:30 in the timezone of the configuration', function (string $timezone, string $moment, bool $runs) {
    config(['frame.schedule.timezone' => $timezone]);

    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event) => str_contains($event->command, 'prune-data-disk'));

    $this->travelTo(CarbonImmutable::parse($moment, 'UTC'));

    expect($event->isDue(app()) && $event->filtersPass(app()))->toBe($runs)
        ->and($event->withoutOverlapping)->toBeTrue();
})->with([
    '03:30 in Brussels, winter' => ['Europe/Brussels', '2026-12-04 02:30:00', true],
    '03:30 in Brussels, summer' => ['Europe/Brussels', '2027-07-04 01:30:00', true],
    '03:30 UTC is 04:30 in Brussels' => ['Europe/Brussels', '2026-12-04 03:30:00', false],
    'a minute later' => ['Europe/Brussels', '2026-12-04 02:31:00', false],
    '03:30 in another timezone' => ['America/New_York', '2026-12-04 08:30:00', true],
]);
