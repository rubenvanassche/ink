<?php

use App\Frame\Actions\RenderColourChartAction;
use App\Frame\Rendering\RenderedFrame;

it('shows the colour chart in measured and adapted ink colours', function () {
    $this->mock(RenderColourChartAction::class)
        ->shouldReceive('execute')
        ->andReturn(new RenderedFrame('colour-chart/default'));

    $this->get(route('preview.colourChart.show'))
        ->assertOk()
        ->assertSee('colour-chart/default/ink.png', false)
        ->assertSee('colour-chart/default/ink-adapted.png', false)
        ->assertSee('colour-chart/default/frame.bin', false);
});
