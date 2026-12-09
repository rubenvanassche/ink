<?php

use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Weather\WeatherReport;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome(photoHeight: 40);

    $this->app->instance(Chrome::class, $this->chrome);
});

it('renders the next slot 5 minutes before it starts', function (string $now, string $slot, string $directory) {
    $this->travelTo(brussels($now));

    $this->artisan('render-device-frame')
        ->expectsOutputToContain("Rendering the frame for slot {$slot}...")
        ->expectsOutputToContain("Frame ready in {$directory}")
        ->assertSuccessful();

    expect((new RenderedFrame($directory))->has('frame.bin'))->toBeTrue();
})->with([
    'during the day' => ['2026-12-04 14:55:00', '2026-12-04 15:00', 'device/2026-12-04/1500'],
    'a minute later' => ['2026-12-04 14:56:00', '2026-12-04 15:00', 'device/2026-12-04/1500'],
    'before the first slot' => ['2026-12-05 06:55:00', '2026-12-05 07:00', 'device/2026-12-05/0700'],
]);

it('renders nothing while the next slot is further away', function (string $now) {
    $this->travelTo(brussels($now));

    $this->artisan('render-device-frame')
        ->expectsOutputToContain('is more than 5 minutes away, nothing to render.')
        ->assertSuccessful();

    expect($this->chrome->urls)->toBeEmpty();
})->with(['2026-12-04 14:54:00', '2026-12-04 15:00:00', '2026-12-04 23:10:00', '2026-12-05 03:00:00']);

it('leaves a frame that already exists', function () {
    $this->travelTo(brussels('2026-12-04 14:57:00'));

    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->artisan('render-device-frame')
        ->expectsOutputToContain('The frame for slot 2026-12-04 15:00 is already in device/2026-12-04/1500.')
        ->assertSuccessful();

    expect($this->chrome->urls)->toBeEmpty();

    $this->artisan('render-device-frame', ['--fresh' => true])->assertSuccessful();

    expect($this->chrome->urls)->toHaveCount(1);
});

it('renders the next slot on request, however far away', function () {
    $this->travelTo(brussels('2026-12-04 23:30:00'));

    $this->artisan('render-device-frame', ['slot' => 'next'])
        ->expectsOutputToContain('Frame ready in device/2026-12-05/0700')
        ->assertSuccessful();
});

it('renders a given slot', function () {
    $this->artisan('render-device-frame', ['slot' => '2026-12-04 09:00'])
        ->expectsOutputToContain('Frame ready in device/2026-12-04/0900')
        ->assertSuccessful();
});

it('refuses a time that is not a slot', function (string $slot, string $error) {
    $this->artisan('render-device-frame', ['slot' => $slot])
        ->expectsOutputToContain($error)
        ->assertFailed();

    expect($this->chrome->urls)->toBeEmpty();
})->with([
    ['2026-12-04 09:30', '2026-12-04 09:30 is not a slot of the schedule.'],
    ['2026-12-04 03:00', '2026-12-04 03:00 is not a slot of the schedule.'],
    ['soon', '`soon` is not a time.'],
]);

it('fails when the frame cannot be rendered', function () {
    $this->app->instance(Chrome::class, new class extends Chrome
    {
        public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false, bool $fullPage = false): void
        {
            throw new RuntimeException('Chrome is gone.');
        }
    });

    $this->artisan('render-device-frame', ['slot' => 'next'])
        ->expectsOutputToContain('Rendering failed: Chrome is gone.')
        ->assertFailed();
});

it('runs every minute in the scheduler', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event) => str_contains($event->command, 'render-device-frame'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('renders a device frame with the weather of an invented situation, and keeps the stored weather', function () {
    $this->travelTo(brussels('2027-02-18 15:55'));

    $kept = (new WeatherReport(brussels('2027-02-18 15:50')))->toJson();

    Cache::forever('weather:report', $kept);

    $this->artisan('render-device-frame', ['slot' => '2027-02-18 16:00', '--weather' => 'storm'])
        ->expectsOutputToContain('Using the invented weather of `storm` instead of Home Assistant.')
        ->assertSuccessful();

    $snapshot = RenderedFrame::forDeviceSlot(brussels('2027-02-18 16:00'))->snapshot();

    expect(collect($snapshot->widgets)->pluck('title')->all())->toBe(['Weer', 'Opgelet', 'Regen', 'Wind'])
        ->and($snapshot->weatherReport->current->windGust)->toBe(110.0)
        ->and(Cache::get('weather:report'))->toBe($kept);
});

it('refuses an unknown situation', function () {
    $this->artisan('render-device-frame', ['slot' => 'next', '--weather' => 'tornado'])
        ->expectsOutputToContain('Unknown situation `tornado`. Known: hittegolf, storm')
        ->assertFailed();
});
