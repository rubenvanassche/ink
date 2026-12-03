<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderColourChartAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Actions\RenderPhotoSampleAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Scenarios\ScenarioRepository;

it('renders every scenario, the catalogue and the colour chart', function () {
    $slugs = app(ScenarioRepository::class)->slugs();

    $this->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->times(count($slugs))
        ->andReturnUsing(fn (string $slug) => new RenderedFrame("{$slug}/default"));

    $this->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->once()
        ->andReturn(new RenderedFrame('catalogue/default'));

    $this->mock(RenderColourChartAction::class)
        ->shouldReceive('execute')
        ->once()
        ->andReturn(new RenderedFrame('colour-chart/default'));

    $this->mock(RenderPhotoSampleAction::class)->shouldNotReceive('execute');

    $this->artisan('render-frames')
        ->expectsOutputToContain("Rendering `{$slugs[0]}`...")
        ->expectsOutputToContain('Rendering `catalogue`...')
        ->expectsOutputToContain('Rendering `colour-chart`...')
        ->expectsOutputToContain('Rendered '.(count($slugs) + 2).' items')
        ->assertSuccessful();
});

it('renders one scenario again, with every option choice and every photo', function () {
    $choices = collect(config('frame.ink_theme.options'))->sum(fn (array $definition) => count($definition['choices']));
    $freshRenders = [];

    $this->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(function (string $slug, array $options = [], ?string $photo = null, bool $fresh = false) use (&$freshRenders) {
            $rendered = RenderedFrame::for($slug, $options);

            if ($fresh) {
                $freshRenders[] = $rendered->directory;
            }

            return $rendered;
        });

    $this->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->andReturn(new RenderedFrame('catalogue/default'));

    $this->mock(RenderPhotoSampleAction::class)
        ->shouldReceive('execute')
        ->times(14)
        ->andReturn(new RenderedFrame('photos/x'));

    $this->artisan('render-frames', ['scenario' => ['2027-02-07_1000_gewone-dag'], '--options' => true, '--photos' => true, '--fresh' => true])
        ->expectsOutputToContain('Rendered '.(1 + $choices + 14).' items')
        ->assertSuccessful();

    expect($freshRenders)->toContain('2027-02-07_1000_gewone-dag/default')
        ->and($freshRenders)->toBe(array_unique($freshRenders));
});
