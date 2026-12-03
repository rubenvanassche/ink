<?php

it('shows the catalogue in screen colours and in inks', function () {
    fakeRenders();

    $this->get(route('preview.catalogue.show'))
        ->assertOk()
        ->assertSee('catalogue/default/screen.png', false)
        ->assertSee('catalogue/default/ink-adapted.png', false)
        ->assertSee(route('preview.design.show', 'catalogue'), false);
});
