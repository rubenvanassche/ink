<?php

use App\Frame\Actions\DitherPhotoWithCacheAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Actions\UnpackFrameAction;
use App\Frame\Data\EventData;
use App\Frame\Inks\InkMap;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use App\Frame\Scenarios\ScenarioRepository;
use App\Models\PhotoFaces;
use App\Photos\FramePhoto;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome(photoHeight: 40);

    $this->app->instance(Chrome::class, $this->chrome);
});

it('renders a scenario to a packed frame, a screen render and two ink previews', function () {
    $rendered = app(RenderFrameAction::class)->execute('2027-02-07_1000_gewone-dag');

    expect($rendered->directory)->toBe('2027-02-07_1000_gewone-dag/default');

    foreach (['screen.png', 'interface.png', 'ink.png', 'ink-adapted.png', 'ink-adapted-reduced.png', 'render.json'] as $file) {
        expect($rendered->has($file))->toBeTrue();
    }

    $bytes = Storage::disk('frames')->get("{$rendered->directory}/frame.bin");

    expect(strlen($bytes))->toBe(960_000);

    $frame = app(UnpackFrameAction::class)->execute($bytes);
    $photoRows = substr($frame->pixels, 0, 1200 * 40);
    $interfaceRows = substr($frame->pixels, 1200 * 40, 1200 * 100);

    expect(strlen(count_chars($photoRows, 3)))->toBeGreaterThan(2)
        ->and(count_chars($interfaceRows, 3))->toBe("\x00")
        ->and($rendered->details())->toMatchArray(['photo_height' => 40, 'frame_bytes' => 960_000]);
});

it('renders the screen theme in full and the ink theme as an interface layer', function () {
    app(RenderFrameAction::class)->execute('2027-02-07_1000_gewone-dag', ['grid' => 'dotted'], 'people/portrait-woman-close-smiling.jpg');

    [$screen, $interface] = array_map(function (string $url) {
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }, $this->chrome->urls);

    expect($screen)->toMatchArray(['theme' => 'screen', 'layer' => 'full', 'photo' => 'people/portrait-woman-close-smiling.jpg', 'options' => ['grid' => 'dotted']])
        ->and($interface)->toMatchArray(['theme' => 'ink', 'layer' => 'interface', 'options' => ['grid' => 'dotted']])
        ->and($interface)->not->toHaveKey('photo');
});

it('reuses a stored render unless asked to render again', function () {
    $action = app(RenderFrameAction::class);

    $first = $action->execute('2027-02-07_1000_gewone-dag');
    $second = $action->execute('2027-02-07_1000_gewone-dag');

    expect($second->directory)->toBe($first->directory)
        ->and($this->chrome->urls)->toHaveCount(2);

    $action->execute('2027-02-07_1000_gewone-dag', fresh: true);

    expect($this->chrome->urls)->toHaveCount(4);
});

it('stores each combination of options and photo in its own folder', function () {
    $action = app(RenderFrameAction::class);

    $default = $action->execute('2027-02-07_1000_gewone-dag', ['grid' => config('frame.ink_theme.options.grid.default')]);
    $dotted = $action->execute('2027-02-07_1000_gewone-dag', ['grid' => 'dotted']);
    $otherPhoto = $action->execute('2027-02-07_1000_gewone-dag', photo: 'foto-07.jpg');

    expect($default->directory)->toBe('2027-02-07_1000_gewone-dag/default')
        ->and([$default->directory, $dotted->directory, $otherPhoto->directory])->toHaveCount(3)->each->toStartWith('2027-02-07_1000_gewone-dag/')
        ->and(array_unique([$default->directory, $dotted->directory, $otherPhoto->directory]))->toHaveCount(3);
});

it('only writes the files the caller needs', function () {
    $rendered = app(RenderFrameAction::class)->execute('2027-02-07_1000_gewone-dag', outputs: [RenderOutput::Frame]);

    expect($this->chrome->urls)->toHaveCount(1)
        ->and($this->chrome->urls[0])->toContain('theme=ink')
        ->and($rendered->has('frame.bin'))->toBeTrue()
        ->and(strlen(Storage::disk('frames')->get("{$rendered->directory}/frame.bin")))->toBe(960_000);

    foreach (['screen.png', 'ink.png', 'ink-adapted.png', 'ink-adapted-reduced.png'] as $file) {
        expect($rendered->has($file))->toBeFalse();
    }
});

it('writes the same frame whatever the caller needs', function () {
    $action = app(RenderFrameAction::class);

    $all = Storage::disk('frames')->get($action->execute('2027-02-07_1000_gewone-dag', fresh: true)->directory.'/frame.bin');
    $only = Storage::disk('frames')->get($action->execute('2027-02-07_1000_gewone-dag', fresh: true, outputs: [RenderOutput::Frame])->directory.'/frame.bin');

    expect($only)->toBe($all);
});

it('renders again when a stored render lacks a file the caller needs, and leaves no stale files behind', function () {
    $action = app(RenderFrameAction::class);

    $action->execute('2027-02-07_1000_gewone-dag', outputs: RenderOutput::forOptions());
    $action->execute('2027-02-07_1000_gewone-dag', outputs: [RenderOutput::InkAdapted]);

    expect($this->chrome->urls)->toHaveCount(1);

    $rendered = $action->execute('2027-02-07_1000_gewone-dag');

    expect($this->chrome->urls)->toHaveCount(3)
        ->and($rendered->hasOutputs(RenderOutput::cases()))->toBeTrue();

    $action->execute('2027-02-07_1000_gewone-dag', fresh: true, outputs: [RenderOutput::Frame]);

    expect($rendered->has('screen.png'))->toBeFalse()
        ->and($rendered->has('ink-adapted.png'))->toBeFalse();
});

it('renders into a given folder with a given moment in the footer', function () {
    $rendered = app(RenderFrameAction::class)->execute(
        '2027-02-07_1000_gewone-dag',
        outputs: [RenderOutput::Frame],
        updatedAt: CarbonImmutable::parse('2026-12-04 15:00', 'Europe/Brussels'),
        into: new RenderedFrame('device/2026-12-04/1500'),
    );

    parse_str(parse_url($this->chrome->urls[0], PHP_URL_QUERY), $query);

    expect($rendered->directory)->toBe('device/2026-12-04/1500')
        ->and($rendered->has('frame.bin'))->toBeTrue()
        ->and($rendered->details()['updated_at'])->toBe('2026-12-04T15:00:00+01:00')
        ->and($query['updated_at'])->toBe('2026-12-04T15:00:00+01:00');
});

it('renders live data through its snapshot and reuses the render only for the same data', function () {
    $snapshot = app(ScenarioRepository::class)->find('2027-02-07_1000_gewone-dag');
    $snapshot->slug = 'live-2027-02-07-1000';

    $action = app(RenderFrameAction::class);
    $into = new RenderedFrame('time-travel/2027-02-07/1000');

    $rendered = $action->execute($snapshot->slug, outputs: [RenderOutput::Frame], into: $into, snapshot: $snapshot);

    expect($rendered->snapshot()->toArray())->toBe($snapshot->toArray())
        ->and($rendered->details()['scenario'])->toBe('live-2027-02-07-1000')
        ->and(parse_url($this->chrome->urls[0], PHP_URL_PATH))->toBe('/snapshots/time-travel/2027-02-07/1000');

    $action->execute($snapshot->slug, outputs: [RenderOutput::Frame], into: $into, snapshot: $snapshot);

    expect($this->chrome->urls)->toHaveCount(1);

    $snapshot->days[0]->events = [new EventData('Nieuw', null, false)];

    $action->execute($snapshot->slug, outputs: [RenderOutput::Frame], into: $into, snapshot: $snapshot);

    expect($this->chrome->urls)->toHaveCount(2)
        ->and($rendered->snapshot()->days[0]->events[0]->title)->toBe('Nieuw');
});

it('crops the photo around its stored faces at the photo height it measured', function () {
    $photo = 'people/portrait-woman-full-length-field.jpg';

    $this->chrome->photoHeight = 300;

    $centred = app(RenderFrameAction::class)->execute('2027-02-07_1000_gewone-dag', photo: $photo)->details()['photo_crop'];

    PhotoFaces::query()->create([
        'photo' => $photo,
        'file_signature' => FramePhoto::signatureOf($photo),
        'detector' => 'fake-detector-1',
        'faces' => [['x' => 0.45, 'y' => 0.7, 'width' => 0.1, 'height' => 0.07, 'score' => 0.9]],
        'detected_at' => now(),
    ]);

    $crop = app(RenderFrameAction::class)->execute('2027-02-07_1000_gewone-dag', photo: $photo, fresh: true)->details()['photo_crop'];

    expect($centred)->toBe(['x' => 0, 'y' => (int) round((2400 - 400) * 0.35), 'width' => 1600, 'height' => 400])
        ->and($crop['height'])->toBe(400)
        ->and($crop['y'])->toBeGreaterThan(1500);
});

it('dithers the photo with the photo tuning of the options and the faces the crop kept', function () {
    $photo = 'people/portrait-woman-close-smiling.jpg';

    PhotoFaces::query()->create([
        'photo' => $photo,
        'file_signature' => FramePhoto::signatureOf($photo),
        'detector' => 'fake-detector-1',
        'faces' => [['x' => 0.4, 'y' => 0.25, 'width' => 0.15, 'height' => 0.2, 'score' => 0.9]],
        'detected_at' => now(),
    ]);

    $this->mock(DitherPhotoWithCacheAction::class)
        ->shouldReceive('execute')
        ->once()
        ->withArgs(fn (string $path, int $width, int $height, ?array $crop, array $faces, ?string $tuning) => count($faces) === 1 && $tuning === 'stronger')
        ->andReturn(new InkMap(1200, 40, str_repeat("\x00", 1200 * 40)));

    app(RenderFrameAction::class)->execute('2027-02-07_1000_gewone-dag', ['photo_tuning' => 'stronger'], $photo, outputs: [RenderOutput::Frame]);
});

it('dithers the photo with the default photo tuning without the option', function () {
    $this->mock(DitherPhotoWithCacheAction::class)
        ->shouldReceive('execute')
        ->once()
        ->withArgs(fn (string $path, int $width, int $height, ?array $crop, array $faces, ?string $tuning) => $tuning === 'careful')
        ->andReturn(new InkMap(1200, 40, str_repeat("\x00", 1200 * 40)));

    app(RenderFrameAction::class)->execute('2027-02-07_1000_gewone-dag', outputs: [RenderOutput::Frame]);
});

it('renders a stored render again when it used another photo tuning, such as one from before the tunings', function () {
    $action = app(RenderFrameAction::class);

    $first = $action->execute('2027-02-07_1000_gewone-dag');

    expect($first->details()['photo_tuning'])->toBe('careful');

    $first->writeDetails([...$first->details(), 'photo_tuning' => null]);
    $action->execute('2027-02-07_1000_gewone-dag');

    expect($this->chrome->urls)->toHaveCount(4)
        ->and($first->details()['photo_tuning'])->toBe('careful');

    $action->execute('2027-02-07_1000_gewone-dag');

    expect($this->chrome->urls)->toHaveCount(4);
});
