<?php

use App\Models\TesseraeDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('approves a waiting device so it collects a token on its next discover', function () {
    TesseraeDevice::factory()->create();

    $this->artisan('approve-device', ['deviceId' => 'seeed_ee02_a1b2c3'])
        ->expectsOutputToContain('Approving `seeed_ee02_a1b2c3` (MAC aa:bb:cc:a1:b2:c3, seeed_ee02, firmware 1.71.0)...')
        ->expectsOutputToContain('Approved.')
        ->assertSuccessful();

    expect(TesseraeDevice::sole())
        ->approved_at->not->toBeNull()
        ->canCollectToken()->toBeTrue();
});

it('fails for a device that never announced itself', function () {
    $this->artisan('approve-device', ['deviceId' => 'nobody'])
        ->expectsOutputToContain('No device `nobody` has announced itself.')
        ->assertFailed();
});

it('lists the devices and their state without an id', function () {
    TesseraeDevice::factory()->create();
    TesseraeDevice::factory()->approved()->create(['device_id' => 'paired_frame', 'mac' => 'aa:bb:cc:00:00:01', 'token_used_at' => now()]);

    $this->artisan('approve-device')
        ->expectsTable(['Device', 'MAC', 'Kind', 'Firmware', 'State', 'Last seen'], [
            ['paired_frame', 'aa:bb:cc:00:00:01', 'seeed_ee02', '1.71.0', 'paired', ''],
            ['seeed_ee02_a1b2c3', 'aa:bb:cc:a1:b2:c3', 'seeed_ee02', '1.71.0', 'waiting for approval', ''],
        ])
        ->expectsOutputToContain('2 devices.')
        ->assertSuccessful();
});

it('says so when no device announced itself', function () {
    $this->artisan('approve-device')
        ->expectsOutputToContain('No device with the Tesserae firmware has announced itself yet.')
        ->assertSuccessful();
});
