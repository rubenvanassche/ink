<?php

it('shows the bands in a frame and links to itself from the navigation', function () {
    $this->get(route('preview.bands.index'))
        ->assertOk()
        ->assertSee(route('bands', ['theme' => 'ink']))
        ->assertSee('<a href="'.route('preview.bands.index').'">Bands</a>', false);
});
