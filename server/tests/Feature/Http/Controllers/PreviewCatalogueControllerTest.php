<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Rendering\RenderedFrame;
use Illuminate\Support\Facades\Storage;

it('shows the catalogue in screen colours and in inks', function () {
    fakeRenders();

    $this->get(route('preview.catalogue.show'))
        ->assertOk()
        ->assertSee('catalogue/default/screen.png', false)
        ->assertSee('catalogue/default/ink-adapted.png', false)
        ->assertSee(route('preview.design.show', 'catalogue'), false);
});

it('sizes the viewer to the rendered catalogue, so the last widgets stay visible', function () {
    fakeFramesDisk();

    Storage::disk('frames')->put('catalogue/default/ink-adapted.png', '');
    imagepng(imagecreatetruecolor(1840, 3654), Storage::disk('frames')->path('catalogue/default/ink-adapted.png'));

    $this->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->andReturn(new RenderedFrame('catalogue/default'));

    $this->get(route('preview.catalogue.show'))
        ->assertOk()
        ->assertSee('<div class="stage" style="width: 1840px; height: 3654px;" data-panel-scale="1840 3654">', false)
        ->assertSee('height="3654"', false)
        ->assertSee('data-panel-scale="1840 3130"', false);
});
