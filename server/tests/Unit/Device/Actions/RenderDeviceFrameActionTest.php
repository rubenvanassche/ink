<?php

use App\Device\Actions\RenderDeviceFrameAction;
use App\Frame\Rendering\Chrome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome(photoHeight: 40);

    $this->app->instance(Chrome::class, $this->chrome);
});

it('renders the frame of a slot into a folder per local day, with only the files the device path needs and the data it showed', function () {
    $rendered = app(RenderDeviceFrameAction::class)->execute(brussels('2026-12-04 15:00'));

    expect($rendered->directory)->toBe('device/2026-12-04/1500')
        ->and(Storage::disk('frames')->files($rendered->directory))->toEqualCanonicalizing([
            'device/2026-12-04/1500/frame.bin',
            'device/2026-12-04/1500/ink-adapted.png',
            'device/2026-12-04/1500/interface.png',
            'device/2026-12-04/1500/render.json',
            'device/2026-12-04/1500/snapshot.json',
        ])
        ->and(strlen(Storage::disk('frames')->get("{$rendered->directory}/frame.bin")))->toBe(960_000)
        ->and($this->chrome->urls)->toHaveCount(1);

    parse_str(parse_url($this->chrome->urls[0], PHP_URL_QUERY), $query);

    expect($query)->toBe(['theme' => 'ink', 'layer' => 'interface'])
        ->and($rendered->snapshot()->updatedAt->toIso8601String())->toBe('2026-12-04T15:00:00+01:00');
});

it('names the folder after the local time of the slot', function () {
    $rendered = app(RenderDeviceFrameAction::class)->execute(brussels('2026-12-05 07:00')->utc());

    expect($rendered->directory)->toBe('device/2026-12-05/0700')
        ->and($rendered->snapshot()->updatedAt->toIso8601String())->toBe('2026-12-05T07:00:00+01:00');
});

it('reuses the frame of a slot unless asked to render again', function () {
    $action = app(RenderDeviceFrameAction::class);

    $action->execute(brussels('2026-12-04 15:00'));
    $action->execute(brussels('2026-12-04 15:00'));

    expect($this->chrome->urls)->toHaveCount(1);

    $action->execute(brussels('2026-12-04 15:00'), fresh: true);

    expect($this->chrome->urls)->toHaveCount(2);
});

it('renders a button press into its own folder', function () {
    $action = app(RenderDeviceFrameAction::class);

    $slot = $action->execute(brussels('2026-12-04 15:00'));
    $press = $action->execute(brussels('2026-12-04 15:12:34'), buttonPress: true);

    expect($press->directory)->toBe('device/2026-12-04/151234-button')
        ->and($press->snapshot()->updatedAt->toIso8601String())->toBe('2026-12-04T15:12:34+01:00')
        ->and($press->snapshot()->photo)->not->toBe($slot->snapshot()->photo)
        ->and($slot->has('frame.bin'))->toBeTrue();
});

it('leaves no empty folder behind when a render fails, and remembers the failure until a render succeeds', function (bool $buttonPress, string $directory) {
    $this->app->instance(Chrome::class, new class extends Chrome
    {
        public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false): void
        {
            throw new RuntimeException('Chrome is gone.');
        }
    });

    Storage::disk('frames')->put('device/2026-12-04/1400/frame.bin', 'frame');

    expect(fn () => app(RenderDeviceFrameAction::class)->execute(brussels('2026-12-04 15:12:34'), buttonPress: $buttonPress))
        ->toThrow(RuntimeException::class, 'Chrome is gone.');

    expect(Storage::disk('frames')->exists($directory))->toBeFalse()
        ->and(Storage::disk('frames')->exists('device/2026-12-04/1400/frame.bin'))->toBeTrue()
        ->and(Cache::get('render:failure'))->toMatchArray(['frame' => $directory, 'message' => 'Chrome is gone.']);

    Storage::disk('frames')->deleteDirectory('device/2026-12-04');

    expect(fn () => app(RenderDeviceFrameAction::class)->execute(brussels('2026-12-04 15:12:34'), buttonPress: $buttonPress))
        ->toThrow(RuntimeException::class);

    expect(Storage::disk('frames')->exists('device/2026-12-04'))->toBeFalse();

    $this->app->instance(Chrome::class, new FakeChrome);

    app(RenderDeviceFrameAction::class)->execute(brussels('2026-12-04 16:00'));

    expect(Cache::get('render:failure'))->toBeNull();
})->with([
    'a button press' => [true, 'device/2026-12-04/151234-button'],
    'a slot' => [false, 'device/2026-12-04/1512'],
]);
