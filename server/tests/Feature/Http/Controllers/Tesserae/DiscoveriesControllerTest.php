<?php

use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->announcement = [
        'device_id' => 'Seeed_EE02_a1b2c3',
        'kind' => 'seeed_ee02',
        'panel_w' => 1200,
        'panel_h' => 1600,
        'fw_version' => '1.71.0',
        'mac' => 'aa:bb:cc:a1:b2:c3',
    ];
});

it('registers a new device at once with a token and the id of the server', function (string $route) {
    $response = $this->postJson(route($route), $this->announcement)
        ->assertOk()
        ->assertJsonPath('registered', true)
        ->assertJsonPath('device_id', 'seeed_ee02_a1b2c3')
        ->assertJsonPath('config.sleep_interval_s', 3600)
        ->assertJsonPath('config.button_wake_s', 0);

    expect(TesseraeDevice::findByToken($response->json('device_token')))
        ->mac->toBe('aa:bb:cc:a1:b2:c3')
        ->firmware->toBe('1.71.0')
        ->and(DeviceRequest::sole())->device_id->toBe('seeed_ee02_a1b2c3')->status->toBe(200);
})->with([
    'discover' => 'tesserae.discoveries.store',
    'register with a pairing code' => 'tesserae.registrations.store',
]);

it('gives a device that lost its token a new one under the same id, and the old token stops working', function () {
    $old = $this->postJson(route('tesserae.discoveries.store'), $this->announcement)->json('device_token');
    $new = $this->postJson(route('tesserae.discoveries.store'), $this->announcement)->json('device_token');

    expect(TesseraeDevice::sole()->device_id)->toBe('seeed_ee02_a1b2c3')
        ->and(TesseraeDevice::findByToken($old))->toBeNull()
        ->and(TesseraeDevice::findByToken($new))->not->toBeNull();
});
