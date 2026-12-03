<?php

it('shows the inks, every pair at three levels and the named mixes', function () {
    $response = $this->get(route('colourChart', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee('Kleurenkaart')
        ->assertSee('rood met geel')
        ->assertSee('12/16 groen')
        ->assertSee('oranje')
        ->assertSee('rood met 4/16 geel');

    expect(substr_count($response->getContent(), 'class="swatch"'))->toBe(6 + 15 * 3 + count(config('inks.mixes')));
});
