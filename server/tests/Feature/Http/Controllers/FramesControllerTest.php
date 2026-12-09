<?php

use App\Frame\Scenarios\ScenarioRepository;

it('renders every scenario in both themes and both layers', function (string $theme, string $layer) {
    foreach (app(ScenarioRepository::class)->slugs() as $slug) {
        $response = $this->get(route('frames.show', ['scenario' => $slug, 'theme' => $theme, 'layer' => $layer]))
            ->assertOk()
            ->assertSee("data-theme=\"{$theme}\"", false);

        $layer === 'interface'
            ? $response->assertDontSee('<img', false)
            : $response->assertSee('<img', false);
    }
})->with(['screen', 'ink'])->with(['full', 'interface']);

it('applies option defaults and overrides', function () {
    $this->get(route('frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'options' => ['grid' => 'dotted']]))
        ->assertOk()
        ->assertSee('data-grid="dotted"', false)
        ->assertSee('data-broom="'.config('frame.ink_theme.options.broom.default').'"', false);
});

it('uses the owner\'s choice of dense weekend dots by default', function () {
    expect(config('frame.ink_theme.options.weekend.default'))->toBe('dots_dense')
        ->and(array_keys(config('frame.ink_theme.options')))->not->toContain('scheme', 'purple', 'card_light', 'rain_bars', 'pumpkins', 'accents', 'colour');

    $this->get(route('frames.show', ['scenario' => '2027-10-25_1700_halloween-afval', 'theme' => 'ink']))
        ->assertOk()
        ->assertDontSee('data-scheme', false)
        ->assertSee('class="w wd dc"', false);
});

it('gives the warning, UV, air quality and pollen widgets an accent and the garbage widgets none', function () {
    $html = $this->get(route('catalogue', ['theme' => 'ink']))->assertOk()->getContent();

    expect($html)->toContain('data-accent="yellow" style="--accent: var(--accent-yellow)"')
        ->and(substr_count($html, 'data-accent='))->toBe(1 + 5 + 6 + 4);

    $html = $this->get(route('frames.show', ['scenario' => '2027-10-25_1700_halloween-afval', 'theme' => 'ink']))->assertOk()->getContent();

    expect($html)->not->toContain('data-accent=')
        ->and($html)->toContain('<div class="bars">');
});

it('colours the warning triangle per code', function () {
    $this->get(route('frames.show', ['scenario' => 'sample-accents', 'theme' => 'ink']))
        ->assertOk()
        ->assertSee('data-accent="yellow" style="--accent: var(--accent-yellow)"', false)
        ->assertSee('data-accent="orange" style="--accent: var(--accent-orange)"', false)
        ->assertSee('data-accent="red" style="--accent: var(--accent-red)"', false)
        ->assertSee('--accent-orange: var(--mix-light-orange-fill);', false)
        ->assertSee('Code oranje');
});

it('colours the lenses of the UV widget on the whole UV scale', function () {
    $html = $this->get(route('catalogue', ['theme' => 'ink']))->assertOk()->getContent();

    foreach (['green', 'yellow', 'orange', 'red', 'violet'] as $accent) {
        expect($html)->toContain("data-accent=\"{$accent}\" style=\"--accent: var(--accent-{$accent})\"");
    }

    expect($html)->toContain('--accent-violet: var(--mix-violet-fill);');
});

it('shows the removed sub lines nowhere', function () {
    $pages = [
        $this->get(route('catalogue', ['theme' => 'ink']))->getContent(),
        $this->get(route('frames.show', ['scenario' => '2027-10-25_1700_halloween-afval', 'theme' => 'ink']))->getContent(),
        $this->get(route('frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'theme' => 'ink']))->getContent(),
    ];

    foreach ($pages as $html) {
        expect($html)->not->toContain('smeren vandaag')
            ->and($html)->not->toContain('vanavond buiten')
            ->and($html)->not->toContain('opladen aub')
            ->and($html)->not->toContain('<span class="wu">vandaag</span>');
    }
});

it('draws the sun widget on the pixel grid with the times below', function () {
    $this->get(route('frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'theme' => 'ink']))
        ->assertOk()
        ->assertSee('<svg class="wsun" width="170" height="56" viewBox="0 0 170 56" shape-rendering="crispEdges"', false)
        ->assertSee('<path class="sun"', false)
        ->assertSee('08:14 – 17:42');

    $this->get(route('frames.show', ['scenario' => '2027-01-14_0700_sneeuw', 'theme' => 'ink']))
        ->assertOk()
        ->assertSee('class="wsun"', false)
        ->assertDontSee('<path class="sun"', false);
});

it('defines every mix that the catalogue and the scenarios use', function () {
    $pages = [
        $this->get(route('catalogue', ['theme' => 'ink']))->getContent(),
        ...collect(app(ScenarioRepository::class)->slugs())
            ->map(fn (string $slug) => $this->get(route('frames.show', ['scenario' => $slug, 'theme' => 'ink']))->getContent()),
    ];

    foreach ($pages as $html) {
        preg_match_all('/var\(--mix-([a-z-]+?)(-fill)?\)/', $html, $used);

        expect($used[1])->not->toBeEmpty();

        foreach (array_unique($used[1]) as $mix) {
            expect($html)->toContain("<pattern id=\"mix-{$mix}\"")
                ->toContain("--mix-{$mix}: url(\"data:image/svg+xml,");
        }
    }
});

it('defines every named mix as a CSS background and an SVG pattern', function () {
    $this->get(route('frames.show', ['scenario' => '2027-10-25_1700_halloween-afval', 'theme' => 'ink']))
        ->assertOk()
        ->assertSee('--mix-orange-fill: url(#mix-orange);', false)
        ->assertSee('--mix-light-blue: url("data:image/svg+xml,', false)
        ->assertSee('<pattern id="mix-orange"', false);
});

it('uses the photo override', function () {
    $this->get(route('frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'photo' => 'foto-07.jpg']))
        ->assertOk()
        ->assertSee(route('scenarioPhotos.show', ['path' => 'foto-07.jpg']), false);
});

it('rejects invalid parameters', function (array $query) {
    $this->getJson(route('frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', ...$query]))
        ->assertUnprocessable();
})->with([
    'unknown theme' => [['theme' => 'neon']],
    'unknown layer' => [['layer' => 'photo']],
    'unknown option' => [['options' => ['sparkle' => 'on']]],
    'removed option' => [['options' => ['scheme' => 'bright']]],
    'unknown choice' => [['options' => ['grid' => 'thick']]],
    'photo outside the folder' => [['photo' => '../../.env']],
]);

it('returns not found for an unknown scenario', function () {
    $this->get(route('frames.show', ['scenario' => 'does-not-exist']))->assertNotFound();
});

it('shows the given moment in the footer instead of the moment of the scenario', function () {
    $this->get(route('frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'theme' => 'ink', 'updated_at' => '2026-12-04T15:00:00+01:00']))
        ->assertOk()
        ->assertSee('Bijgewerkt vr 4 dec · 15u')
        ->assertDontSee('Bijgewerkt zo 7 feb · 10u');

    $this->get(route('frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'theme' => 'ink']))
        ->assertOk()
        ->assertSee('Bijgewerkt zo 7 feb · 10u');
});

it('places the photo of the screen theme by its crop', function () {
    $this->get(route('frames.show', ['scenario' => '2027-02-07_1000_gewone-dag', 'theme' => 'screen', 'layer' => 'full', 'photo' => 'people/portrait-woman-full-length-field.jpg']))
        ->assertOk()
        ->assertSee('style="object-fit: fill; left: 0%; top: -56.304%; width: 100%; height: 260.87%"', false);
});
