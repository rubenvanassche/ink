<?php

use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->device = TesseraeDevice::factory()->approved()->create();
    $this->token = $this->device->issueToken();
});

it('logs a single line and marks an error', function () {
    $this->postJson(route('tesserae.logs.store', 'seeed_ee02_a1b2c3'), ['level' => 'error', 'msg' => 'SPI write timeout'], ['Authorization' => "Bearer {$this->token}"])
        ->assertOk()
        ->assertJsonPath('stored', true);

    expect(DeviceRequest::sole())
        ->endpoint->toBe('log')
        ->extra->toMatchArray(['level' => 'error', 'message' => 'SPI write timeout'])
        ->and(DeviceRequest::sole()->problems())->toBe(['Device log: SPI write timeout']);
});

it('keeps the start of a log batch', function () {
    $batch = "# tesserae-log v1 fw=1.71.0 boot=3 reset=deepsleep wake=timer epoch=1765000000\nI (123) main: hello\n";

    $this->call('POST', route('tesserae.logs.store', 'seeed_ee02_a1b2c3'), [], [], [], [
        'HTTP_AUTHORIZATION' => "Bearer {$this->token}",
        'CONTENT_TYPE' => 'text/plain; charset=utf-8',
    ], $batch)->assertOk()->assertJsonPath('bytes', strlen($batch));

    expect(DeviceRequest::sole()->extra)->toMatchArray(['bytes' => strlen($batch), 'text' => $batch])
        ->and(DeviceRequest::sole()->problems())->toBe([]);
});
