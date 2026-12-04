<?php

use App\Frame\Actions\RenderIconSheetAction;
use App\Frame\Rendering\RenderedFrame;

it('shows the current set from one render', function () {
    $this->mock(RenderIconSheetAction::class)
        ->shouldReceive('execute')
        ->andReturn(new RenderedFrame('icon-sheet/default'));

    $this->get(route('preview.icons.index'))
        ->assertOk()
        ->assertSee('icon-sheet/default/ink-adapted.png', false)
        ->assertSee('Current set')
        ->assertSee('sunglasses')
        ->assertSee('weather-thunderstorm')
        ->assertSee('cake-small')
        ->assertSee('data-panel-pixels data-panel-src="'.(new RenderedFrame('icon-sheet/default'))->url('ink-adapted.png').'"', false);
});
