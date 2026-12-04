<?php

use App\Frame\Actions\RenderDateCardSheetAction;
use App\Frame\Rendering\RenderedFrame;

it('shows all cards and the open choices from one render, marked for real size mode', function () {
    $this->mock(RenderDateCardSheetAction::class)
        ->shouldReceive('execute')
        ->with(false)
        ->andReturn(new RenderedFrame('date-card-sheet/default'));

    $html = $this->get(route('preview.dateCards.index'))
        ->assertOk()
        ->assertSee('date-card-sheet/default/ink-adapted.png', false)
        ->assertSee('Open choices')
        ->assertSee('Kerstavond')
        ->assertSee('regendag-zwaar-wolk')
        ->getContent();

    expect(substr_count($html, 'data-panel-pixels '))->toBe(38 + 6);
});
