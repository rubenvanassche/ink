<?php

use App\Frame\Actions\RenderDateCardSheetAction;
use App\Frame\Rendering\Chrome;
use Tests\Support\FakeChrome;

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome;

    $this->app->instance(Chrome::class, $this->chrome);
});

it('renders the sheet in both themes and snaps the ink render', function () {
    $rendered = app(RenderDateCardSheetAction::class)->execute();

    expect($rendered->directory)->toBe('date-card-sheet/default')
        ->and($rendered->has('ink-adapted.png'))->toBeTrue()
        ->and($rendered->has('screen.png'))->toBeTrue()
        ->and($rendered->details()['width'])->toBe(1368)
        ->and($this->chrome->urls)->toHaveCount(2)
        ->and($this->chrome->urls[0])->toContain('/date-card-sheet')->toContain('theme=screen')
        ->and($this->chrome->urls[1])->toContain('theme=ink');
});

it('keeps an earlier render unless asked for a fresh one', function () {
    app(RenderDateCardSheetAction::class)->execute();
    app(RenderDateCardSheetAction::class)->execute();

    expect($this->chrome->urls)->toHaveCount(2);

    app(RenderDateCardSheetAction::class)->execute(fresh: true);

    expect($this->chrome->urls)->toHaveCount(4);
});
