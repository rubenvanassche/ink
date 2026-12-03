<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderedFrame;

it('renders every choice of every option and marks the defaults', function () {
    $rendered = [];

    $this->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(function (string $slug, array $options) use (&$rendered) {
            $rendered[] = $options;

            return new RenderedFrame("{$slug}/".key($options).'-'.current($options));
        });

    $this->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(function (array $options) use (&$rendered) {
            $rendered[] = $options;

            return new RenderedFrame('catalogue/'.key($options).'-'.current($options));
        });

    $response = $this->get(route('preview.options.index'))->assertOk();

    $definitions = config('frame.ink_theme.options');

    foreach ($definitions as $key => $definition) {
        $response->assertSee($definition['label']);

        foreach ($definition['choices'] as $choice => $label) {
            $response->assertSee($label)->assertSee("{$key}-{$choice}/ink-adapted.png", false);
        }
    }

    expect($rendered)->toHaveCount(collect($definitions)->sum(fn (array $definition) => count($definition['choices'])));

    $response->assertSee('current default');
});

it('shows every crop of an option with more than one crop', function () {
    config()->set('frame.ink_theme.options', [
        'card_light' => [
            'label' => 'Light colours on the black date card',
            'default' => 'white',
            'choices' => ['white' => 'White'],
            'preview' => ['scenario' => 'catalogue', 'crops' => [[540, 212, 200, 196], [1020, 564, 200, 196]]],
        ],
    ]);

    $this->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->once()
        ->andReturn(new RenderedFrame('catalogue/default'));

    $this->get(route('preview.options.index'))
        ->assertOk()
        ->assertSee('background-position: -1080px -424px', false)
        ->assertSee('background-position: -2040px -1128px', false);
});
