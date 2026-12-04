<?php

use App\Frame\Scenarios\ScenarioRepository;

it('links every scenario and the other preview pages', function () {
    $response = $this->get(route('preview.index'))->assertOk();

    foreach (app(ScenarioRepository::class)->slugs() as $slug) {
        $response->assertSee(route('preview.frames.show', $slug), false);
    }

    $response->assertSee(route('preview.options.index'), false)
        ->assertSee(route('preview.catalogue.show'), false)
        ->assertSee(route('preview.faces.index'), false)
        ->assertSee(route('preview.icons.index'), false);
});

it('redirects the root to the preview index', function () {
    $this->get('/')->assertRedirect('/preview');
});
