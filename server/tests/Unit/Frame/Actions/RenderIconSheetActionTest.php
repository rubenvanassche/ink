<?php

use App\Frame\Actions\RenderIconSheetAction;
use App\Frame\Rendering\Chrome;
use Tests\Support\FakeChrome;

it('renders the icon sheet in the ink theme and snaps it to inks', function () {
    fakeFramesDisk();

    $chrome = new FakeChrome;
    $this->app->instance(Chrome::class, $chrome);

    $rendered = app(RenderIconSheetAction::class)->execute();

    expect($rendered->directory)->toBe('icon-sheet/default')
        ->and($rendered->has('ink-adapted.png'))->toBeTrue()
        ->and($rendered->details()['width'])->toBe(1200)
        ->and($chrome->urls)->toHaveCount(1)
        ->and($chrome->urls[0])->toContain('/icon-sheet')->toContain('theme=ink');

    app(RenderIconSheetAction::class)->execute();

    expect($chrome->urls)->toHaveCount(1);
});
