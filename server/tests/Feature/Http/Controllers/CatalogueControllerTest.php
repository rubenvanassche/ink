<?php

it('renders the catalogue in both themes', function (string $theme) {
    $this->get(route('catalogue', ['theme' => $theme]))
        ->assertOk()
        ->assertSee('Alle datumkaarten en widgets')
        ->assertSee('Kortste dag')
        ->assertSee("data-theme=\"{$theme}\"", false);
})->with(['screen', 'ink']);
