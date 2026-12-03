<?php

use App\Frame\Actions\RenderColourChartAction;
use App\Frame\Rendering\Chrome;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChrome;

it('renders the colour chart to a frame file', function () {
    Storage::fake('frames');

    $chrome = new FakeChrome;
    $this->app->instance(Chrome::class, $chrome);

    $rendered = app(RenderColourChartAction::class)->execute();

    expect($rendered->directory)->toBe('colour-chart/default')
        ->and(filesize($rendered->path('frame.bin')))->toBe(960_000)
        ->and($rendered->has('ink.png'))->toBeTrue()
        ->and($rendered->has('ink-adapted.png'))->toBeTrue()
        ->and($chrome->urls)->toHaveCount(1)
        ->and($chrome->urls[0])->toContain('/colour-chart')->toContain('theme=ink');
});
