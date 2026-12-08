<?php

use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('refuses pairing codes, so the firmware opens its setup page again, and logs why', function () {
    $this->postJson(route('tesserae.registrations.store'), ['device_id' => 'Seeed_EE02_a1b2c3', 'mac' => 'aa:bb:cc:a1:b2:c3'], ['X-Pairing-Code' => '482917'])
        ->assertForbidden()
        ->assertJsonPath('status', 403);

    expect(DeviceRequest::sole())
        ->protocol->toBe('tesserae')
        ->endpoint->toBe('register')
        ->status->toBe(403)
        ->and(DeviceRequest::sole()->problems())->toContain('Pairing code sent, leave it empty during setup');
});
