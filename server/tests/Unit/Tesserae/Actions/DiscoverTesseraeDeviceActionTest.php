<?php

use App\Models\TesseraeDevice;
use App\Tesserae\Actions\DiscoverTesseraeDeviceAction;
use App\Tesserae\TesseraeAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function announcement(array $overrides = []): array
{
    return [
        'device_id' => 'Seeed_EE02_a1b2c3',
        'kind' => 'seeed_ee02',
        'panel_w' => 1200,
        'panel_h' => 1600,
        'fw_version' => '1.71.0',
        'mac' => 'aa:bb:cc:a1:b2:c3',
        ...$overrides,
    ];
}

function discover(array $overrides = []): TesseraeAnswer
{
    return app(DiscoverTesseraeDeviceAction::class)->execute(announcement($overrides), brussels('2026-12-04 15:20:00'));
}

it('remembers a new device as waiting for approval and gives it no token', function () {
    $answer = discover();

    expect($answer->status)->toBe(200)
        ->and($answer->body)->toMatchArray(['registered' => false, 'discovered' => true, 'retry_after_s' => 60])
        ->and($answer->body)->not->toHaveKey('device_token')
        ->and($answer->problem)->toBe('Waiting for approval, run `php artisan approve-device seeed_ee02_a1b2c3`')
        ->and(TesseraeDevice::sole())
        ->device_id->toBe('seeed_ee02_a1b2c3')
        ->mac->toBe('aa:bb:cc:a1:b2:c3')
        ->kind->toBe('seeed_ee02')
        ->firmware->toBe('1.71.0')
        ->approved_at->toBeNull()
        ->token_hash->toBeNull();
});

it('keeps a device waiting on every wake until the owner approves it', function () {
    discover();
    discover();

    expect(discover()->body['registered'])->toBeFalse()
        ->and(TesseraeDevice::count())->toBe(1);
});

it('hands an approved device a token, and stores only its hash', function () {
    discover();

    TesseraeDevice::sole()->approve();

    $answer = discover();
    $token = $answer->body['device_token'];

    expect($answer->body)->toMatchArray([
        'registered' => true,
        'device_id' => 'seeed_ee02_a1b2c3',
        'device_id_changed' => true,
        'config' => ['sleep_interval_s' => 3600, 'button_wake_s' => 0],
        'server_time' => brussels('2026-12-04 15:20:00')->getTimestamp(),
    ])
        ->and($answer->headers)->toBe(['X-Tesserae-Device-Id' => 'seeed_ee02_a1b2c3', 'X-Tesserae-Device-Id-Changed' => 'true'])
        ->and($token)->toMatch('/^[A-Za-z0-9]{40}$/')
        ->and(TesseraeDevice::sole()->token_hash)->toBe(hash('sha256', $token))
        ->and(TesseraeDevice::findByToken($token)?->device_id)->toBe('seeed_ee02_a1b2c3');
});

it('gives a new token on every discover until the device uses one, so a lost answer costs nothing', function () {
    discover();
    TesseraeDevice::sole()->approve();

    $first = discover()->body['device_token'];
    $second = discover()->body['device_token'];

    expect($second)->not->toBe($first)
        ->and(TesseraeDevice::findByToken($first))->toBeNull()
        ->and(TesseraeDevice::findByToken($second))->not->toBeNull();
});

it('gives no token to a discover from a paired MAC address, and keeps the old token working', function () {
    discover();
    TesseraeDevice::sole()->approve();
    $token = discover()->body['device_token'];
    TesseraeDevice::sole()->update(['token_used_at' => now()]);

    $answer = discover();

    expect($answer->body)->toMatchArray(['registered' => false, 'repair_required' => true])
        ->and($answer->problem)->toBe('Asks to pair again without its token, run `php artisan approve-device seeed_ee02_a1b2c3` to allow it')
        ->and(TesseraeDevice::sole()->repair_requested_at)->not->toBeNull()
        ->and(TesseraeDevice::findByToken($token))->not->toBeNull();
});

it('pairs a device again after the owner approves it again, and then the old token stops working', function () {
    discover();
    TesseraeDevice::sole()->approve();
    $old = discover()->body['device_token'];
    TesseraeDevice::sole()->update(['token_used_at' => now()]);
    discover();

    TesseraeDevice::sole()->approve();

    $new = discover()->body['device_token'];

    expect($new)->toBeString()
        ->and(TesseraeDevice::findByToken($old))->toBeNull()
        ->and(TesseraeDevice::sole()->repair_requested_at)->toBeNull();
});

it('refuses a missing or placeholder MAC address', function (mixed $mac) {
    $answer = discover(['mac' => $mac]);

    expect($answer->status)->toBe(400)
        ->and(TesseraeDevice::count())->toBe(0);
})->with([
    'missing' => null,
    'empty' => '',
    'zeros' => '00:00:00:00:00:00',
    'broadcast' => 'FF:FF:FF:FF:FF:FF',
    'stringified null' => 'None',
    'too short' => 'aa:bb:cc',
    'not text' => [[1, 2]],
]);

it('reads a MAC address with capitals or dashes as the same device', function () {
    discover(['mac' => 'AA-BB-CC-A1-B2-C3']);
    discover();

    expect(TesseraeDevice::sole()->mac)->toBe('aa:bb:cc:a1:b2:c3');
});

it('makes a lowercase id that fits the firmware when the announced one does not', function (mixed $announced, string $id) {
    discover(['device_id' => $announced]);

    expect(TesseraeDevice::sole()->device_id)->toBe($id);
})->with([
    'capitals' => ['Kitchen Frame', 'kitchen_frame'],
    'starts with a digit' => ['13inch', 'tesserae_a1b2c3'],
    'missing' => [null, 'tesserae_a1b2c3'],
    'too long' => [str_repeat('a', 40), str_repeat('a', 32)],
]);

it('keeps two devices with the same announced id apart', function () {
    discover();
    discover(['mac' => 'aa:bb:cc:d4:e5:f6', 'device_id' => 'Seeed_EE02_a1b2c3']);

    expect(TesseraeDevice::orderBy('id')->pluck('device_id')->all())->toBe(['seeed_ee02_a1b2c3', 'seeed_ee02_a1b2c3_d4e5f6']);
});
