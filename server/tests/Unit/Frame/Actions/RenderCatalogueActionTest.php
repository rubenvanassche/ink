<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Rendering\Chrome;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChrome;

it('renders the catalogue in screen colours and in inks', function () {
    Storage::fake('frames');

    $chrome = new FakeChrome;
    $this->app->instance(Chrome::class, $chrome);

    $rendered = app(RenderCatalogueAction::class)->execute(['card_light' => 'yellow']);

    expect($rendered->has('screen.png'))->toBeTrue()
        ->and($rendered->has('ink.png'))->toBeTrue()
        ->and($rendered->has('ink-adapted.png'))->toBeTrue()
        ->and(getimagesize($rendered->path('ink.png'))[0])->toBe(1840)
        ->and($chrome->urls[0])->toContain('theme=screen')
        ->and($chrome->urls[1])->toContain('theme=ink')->toContain('card_light%5D=yellow');
});
