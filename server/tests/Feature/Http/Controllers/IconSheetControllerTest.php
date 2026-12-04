<?php

it('renders every tile of the icon sheet in the ink theme', function () {
    $response = $this->get(route('iconSheet', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee('data-theme="ink"', false)
        ->assertSee('Nonkel Jan');

    expect(substr_count($response->getContent(), 'class="tile'))->toBeGreaterThan(25);
});
