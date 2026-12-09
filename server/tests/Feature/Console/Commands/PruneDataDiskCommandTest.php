<?php

use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->travelTo(brussels('2026-12-04 03:30'));
});

it('deletes the device frames of days older than four weeks and the dithered photos not used since', function () {
    $disk = Storage::disk('frames');

    $disk->put('device/2026-11-05/1500/frame.bin', 'frame');
    $disk->put('device/2026-11-06/0700/frame.bin', 'frame');
    $disk->put('photo-cache/old.bin', 'photo');
    $disk->put('photo-cache/used.bin', 'photo');
    touch($disk->path('photo-cache/old.bin'), brussels('2026-11-01 12:00')->getTimestamp());

    $this->artisan('prune-data-disk')
        ->expectsOutputToContain('Deleting frames/device/2026-11-05...')
        ->expectsOutputToContain('Deleted 1 day folders of device frames and 1 unused dithered photos from before 2026-11-06.')
        ->assertSuccessful();

    expect($disk->directories('device'))->toBe(['device/2026-11-06'])
        ->and($disk->files('photo-cache'))->toBe(['photo-cache/used.bin']);
});

it('lets model:prune delete the device log rows older than four weeks', function () {
    DeviceRequest::factory()->create(['requested_at' => brussels('2026-11-05 15:00')->utc()]);
    DeviceRequest::factory()->create(['requested_at' => brussels('2026-12-04 07:00')->utc()]);

    $this->artisan('model:prune', ['--model' => [DeviceRequest::class]])->assertSuccessful();

    expect(DeviceRequest::count())->toBe(1);
});
