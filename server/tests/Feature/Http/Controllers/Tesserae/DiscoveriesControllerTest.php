<?php

use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(brussels('2026-12-04 15:20:00'));

    $this->announcement = [
        'device_id' => 'Seeed_EE02_a1b2c3',
        'kind' => 'seeed_ee02',
        'panel_w' => 1200,
        'panel_h' => 1600,
        'fw_version' => '1.71.0',
        'mac' => 'aa:bb:cc:a1:b2:c3',
    ];
});

it('tells a new device to wait for approval and logs it as a problem', function () {
    $this->postJson(route('tesserae.discoveries.store'), $this->announcement)
        ->assertOk()
        ->assertJsonPath('registered', false)
        ->assertJsonPath('discovered', true)
        ->assertJsonPath('retry_after_s', 60)
        ->assertJsonMissingPath('device_token')
        ->assertHeader('Date');

    expect(DeviceRequest::sole())
        ->protocol->toBe('tesserae')
        ->endpoint->toBe('discover')
        ->device_id->toBe('seeed_ee02_a1b2c3')
        ->firmware->toBe('1.71.0')
        ->status->toBe(200)
        ->sleep_seconds->toBe(60)
        ->extra->toMatchArray(['mac' => 'aa:bb:cc:a1:b2:c3', 'announced_id' => 'Seeed_EE02_a1b2c3', 'kind' => 'seeed_ee02', 'registered' => false])
        ->and(DeviceRequest::sole()->problems())->toBe(['Waiting for approval, run `php artisan approve-device seeed_ee02_a1b2c3`']);
});

it('hands out the token and the id of the server once the device is approved', function () {
    $this->postJson(route('tesserae.discoveries.store'), $this->announcement);

    TesseraeDevice::sole()->approve();

    $response = $this->postJson(route('tesserae.discoveries.store'), $this->announcement)
        ->assertOk()
        ->assertJsonPath('registered', true)
        ->assertJsonPath('device_id', 'seeed_ee02_a1b2c3')
        ->assertJsonPath('device_id_changed', true)
        ->assertJsonPath('config.sleep_interval_s', 3600)
        ->assertJsonPath('config.button_wake_s', 0)
        ->assertHeader('X-Tesserae-Device-Id', 'seeed_ee02_a1b2c3')
        ->assertHeader('X-Tesserae-Device-Id-Changed', 'true');

    expect($response->json('device_token'))->toMatch('/^[A-Za-z0-9]{40}$/')
        ->and(DeviceRequest::latest('id')->first()->problems())->toBe([]);
});

it('answers 400 without a usable MAC address', function () {
    $this->postJson(route('tesserae.discoveries.store'), [...$this->announcement, 'mac' => '00:00:00:00:00:00'])
        ->assertStatus(400)
        ->assertJsonPath('status', 400);

    expect(DeviceRequest::sole()->problems())->toBe(['Server answered 400', 'Discover without a usable MAC address']);
});

it('limits discover requests per address', function () {
    foreach (range(1, 30) as $attempt) {
        $this->postJson(route('tesserae.discoveries.store'), $this->announcement)->assertOk();
    }

    $this->postJson(route('tesserae.discoveries.store'), $this->announcement)->assertStatus(429);
});
