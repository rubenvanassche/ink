<?php

use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome(photoHeight: 40);

    $this->app->instance(Chrome::class, $this->chrome);
});

it('renders the next slot 5 minutes before it starts', function (string $now, string $directory) {
    $this->travelTo(brussels($now));

    $this->artisan('render-device-frame')
        ->expectsOutputToContain("Frame ready in {$directory}")
        ->assertSuccessful();

    expect((new RenderedFrame($directory))->has('frame.bin'))->toBeTrue();
})->with([
    'during the day' => ['2026-12-04 14:55:00', 'device/2026-12-04/1500'],
    'before the first slot' => ['2026-12-05 06:56:00', 'device/2026-12-05/0700'],
]);

it('renders nothing while the next slot is further away, unless asked for the next slot', function () {
    $this->travelTo(brussels('2026-12-04 23:10:00'));

    $this->artisan('render-device-frame')->assertSuccessful();

    expect($this->chrome->urls)->toBeEmpty();

    $this->artisan('render-device-frame', ['--next' => true])
        ->expectsOutputToContain('Frame ready in device/2026-12-05/0700')
        ->assertSuccessful();
});

it('leaves a frame that already exists, unless asked to render it again', function () {
    $this->travelTo(brussels('2026-12-04 14:57:00'));

    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->artisan('render-device-frame')->assertSuccessful();

    expect($this->chrome->urls)->toBeEmpty();

    $this->artisan('render-device-frame', ['--fresh' => true])->assertSuccessful();

    expect($this->chrome->urls)->toHaveCount(1);
});

it('fails when the frame cannot be rendered', function () {
    $this->app->instance(Chrome::class, new class extends Chrome
    {
        public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false): void
        {
            throw new RuntimeException('Chrome is gone.');
        }
    });

    $this->artisan('render-device-frame', ['--next' => true])
        ->expectsOutputToContain('Rendering failed: Chrome is gone.')
        ->assertFailed();
});
