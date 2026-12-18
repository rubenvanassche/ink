<?php

use App\Frame\Actions\RenderFrameAction;
use App\Frame\Data\EventData;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Photos\Crop\FramePhotoCrops;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome(photoHeight: 40);

    $this->app->instance(Chrome::class, $this->chrome);

    $this->folder = new RenderedFrame('device/2027-02-07/1000');
});

/** @return array<int, int> the packed ink codes of a row of the frame */
function packedRow(string $bytes, int $row): array
{
    return array_unique(array_map(ord(...), str_split(substr($bytes, $row * 600, 600))));
}

it('renders a snapshot through Chrome to the panel bytes, the ink picture and its details', function () {
    $rendered = app(RenderFrameAction::class)->execute(scenario('2027-02-07_1000_gewone-dag'), $this->folder);

    $bytes = Storage::disk('frames')->get("{$rendered->directory}/frame.bin");

    parse_str(parse_url($this->chrome->urls[0], PHP_URL_QUERY), $query);

    expect(strlen($bytes))->toBe(960_000)
        ->and(count(packedRow($bytes, 0)))->toBeGreaterThan(2)
        ->and(packedRow($bytes, 100))->toBe([0x00])
        ->and($rendered->has('ink-adapted.png'))->toBeTrue()
        ->and($rendered->snapshot()->slug)->toBe('2027-02-07_1000_gewone-dag')
        ->and(parse_url($this->chrome->urls[0], PHP_URL_PATH))->toBe('/snapshots/device/2027-02-07/1000')
        ->and($query)->toBe(['theme' => 'ink', 'layer' => 'interface'])
        ->and(json_decode(Storage::disk('frames')->get("{$rendered->directory}/render.json"), true))->toMatchArray(['photo' => scenario('2027-02-07_1000_gewone-dag')->photo]);
});

it('reuses a render of the same data and renders again when the data changes or when asked to', function () {
    $frame = scenario('2027-02-07_1000_gewone-dag');
    $action = app(RenderFrameAction::class);

    $action->execute($frame, $this->folder);
    $action->execute($frame, $this->folder);

    expect($this->chrome->urls)->toHaveCount(1);

    $action->execute($frame, $this->folder, fresh: true);

    expect($this->chrome->urls)->toHaveCount(2);

    $frame->days[0]->events = [new EventData('Nieuw', null, false)];

    $action->execute($frame, $this->folder);

    expect($this->chrome->urls)->toHaveCount(3)
        ->and($this->folder->snapshot()->days[0]->events[0]->title)->toBe('Nieuw');
});

it('takes the photo height from the rows the interface leaves transparent, also when column 0 is drawn', function () {
    $this->chrome->photoHeight = 300;
    $this->chrome->opaqueLeftColumn = true;

    $rendered = app(RenderFrameAction::class)->execute(scenario('2027-02-07_1000_gewone-dag'), $this->folder);

    $bytes = Storage::disk('frames')->get("{$rendered->directory}/frame.bin");

    expect(count(packedRow($bytes, 299)))->toBeGreaterThan(1)
        ->and(packedRow($bytes, 300))->toBe([0x00]);
});

it('crops the photo by the crop rule of its faces', function () {
    $frame = scenario('2027-02-07_1000_gewone-dag');
    $frame->photo = 'people/portrait-woman-full-length-field.jpg';

    $this->chrome->photoHeight = 300;

    $rendered = app(RenderFrameAction::class)->execute($frame, $this->folder);

    $crop = json_decode(Storage::disk('frames')->get("{$rendered->directory}/render.json"), true)['photo_crop'];

    expect($crop)->toBe(app(FramePhotoCrops::class)->forPhoto($frame->photo, 1200, 300)->rectangle())
        ->and($crop['y'])->not->toBe((int) round((2400 - 400) / 2));
});
