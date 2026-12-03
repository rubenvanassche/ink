<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderColourChartAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderedFrame;

it('renders a frame again and returns to its page', function () {
    $this->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->withArgs(fn (string $slug, array $options = [], ?string $photo = null, bool $fresh = false) => $slug === '2027-02-07_1000_gewone-dag' && $photo === 'foto-07.jpg' && $fresh)
        ->once()
        ->andReturn(new RenderedFrame('2027-02-07_1000_gewone-dag/other'));

    $this->post(route('preview.renders.store'), ['scenario' => '2027-02-07_1000_gewone-dag', 'photo' => 'foto-07.jpg'])
        ->assertRedirect(route('preview.frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'photo' => 'foto-07.jpg']));
});

it('renders the catalogue again', function () {
    $this->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->withArgs(fn (array $options = [], bool $fresh = false) => $fresh)
        ->once()
        ->andReturn(new RenderedFrame('catalogue/default'));

    $this->post(route('preview.renders.store'), ['scenario' => 'catalogue'])
        ->assertRedirect(route('preview.catalogue.show'));
});

it('renders the colour chart again', function () {
    $this->mock(RenderColourChartAction::class)
        ->shouldReceive('execute')
        ->withArgs(fn (bool $fresh = false) => $fresh)
        ->once()
        ->andReturn(new RenderedFrame('colour-chart/default'));

    $this->post(route('preview.renders.store'), ['scenario' => 'colour-chart'])
        ->assertRedirect(route('preview.colourChart.show'));
});

it('refuses an unknown scenario', function () {
    $this->postJson(route('preview.renders.store'), ['scenario' => 'does-not-exist'])->assertUnprocessable();
});
