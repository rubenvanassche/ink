<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderedFrame;
use Illuminate\Support\Facades\Storage;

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

    expect($rendered)->toHaveCount(collect($definitions)->sum(fn (array $definition) => count($definition['choices'])
        * (1 + count($definition['preview']['frames'] ?? []) + count($definition['preview']['sections'] ?? []))));

    $response->assertSee('current default');
});

it('shows whole frames per choice, reduced in linear light and linked at 1:1, and crops of more scenarios', function () {
    config()->set('frame.ink_theme.options', [
        'colour' => [
            'label' => 'Colour outside the photo',
            'default' => 'quiet',
            'choices' => ['quiet' => 'Quiet', 'warm' => 'Warm'],
            'preview' => [
                'scenario' => '2026-12-24_1600_kerstavond',
                'frames' => ['2026-12-24_1600_kerstavond', '2027-02-07_1000_gewone-dag'],
                'zoom' => 1,
                'crops' => [[44, 592, 660, 200]],
                'sections' => [['scenario' => 'catalogue', 'crops' => [[540, 212, 200, 196]]]],
            ],
        ],
    ]);

    $this->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(fn (string $slug, array $options) => new RenderedFrame("{$slug}/".current($options)));

    $this->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(fn (array $options) => new RenderedFrame('catalogue/'.current($options)));

    fakeFramesDisk();

    Storage::disk('frames')->put('catalogue/warm/ink-adapted.png', '');
    imagepng(imagecreatetruecolor(1840, 3654), Storage::disk('frames')->path('catalogue/warm/ink-adapted.png'));

    $this->get(route('preview.options.index'))
        ->assertOk()
        ->assertSee('2027-02-07_1000_gewone-dag/warm/ink-adapted-reduced.png', false)
        ->assertSee('2027-02-07_1000_gewone-dag/warm/ink-adapted.png', false)
        ->assertSee('2026-12-24_1600_kerstavond/quiet/ink-adapted-reduced.png', false)
        ->assertSee('background-position: -44px -592px', false)
        ->assertSee('catalogue/warm/ink-adapted.png', false)
        ->assertSee('background-size: 1840px 3654px; background-position: -540px -212px', false)
        ->assertSee('data-panel-crop="44 592 660 200"', false)
        ->assertSee('data-panel-crop="540 212 200 196"', false);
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
