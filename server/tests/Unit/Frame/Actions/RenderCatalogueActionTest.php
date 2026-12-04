<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderOutput;
use Tests\Support\FakeChrome;

it('renders the catalogue in screen colours and in inks', function () {
    fakeFramesDisk();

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

it('skips the screen render and the measured preview when the caller only needs the adapted one', function () {
    fakeFramesDisk();

    $chrome = new FakeChrome;
    $this->app->instance(Chrome::class, $chrome);

    $action = app(RenderCatalogueAction::class);

    $rendered = $action->execute(['card_light' => 'yellow'], outputs: RenderOutput::forOptions());

    expect($chrome->urls)->toHaveCount(1)
        ->and($chrome->urls[0])->toContain('theme=ink')
        ->and($rendered->has('ink-adapted.png'))->toBeTrue()
        ->and($rendered->has('screen.png'))->toBeFalse()
        ->and($rendered->has('ink.png'))->toBeFalse();

    $action->execute(['card_light' => 'yellow'], outputs: RenderOutput::forOptions());

    expect($chrome->urls)->toHaveCount(1);
});

it('renders the whole catalogue page, however long it grows', function () {
    fakeFramesDisk();

    $this->app->instance(Chrome::class, new FakeChrome(pageHeight: 3654));

    $rendered = app(RenderCatalogueAction::class)->execute(fresh: true);

    expect(getimagesize($rendered->path('screen.png'))[1])->toBe(3654)
        ->and(getimagesize($rendered->path('ink.png'))[1])->toBe(3654)
        ->and(getimagesize($rendered->path('ink-adapted.png'))[1])->toBe(3654);
});
