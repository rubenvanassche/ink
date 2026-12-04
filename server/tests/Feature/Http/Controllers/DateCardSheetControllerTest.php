<?php

it('shows every card and every choice in the ink theme', function () {
    $html = $this->get(route('dateCardSheet', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee('data-theme="ink"', false)
        ->assertSee('Open keuzes')
        ->assertSee('Kerst stap 7')
        ->getContent();

    expect(substr_count($html, 'class="w wd dc"'))->toBe(38 + 6);
});
