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

it('gives the warning widget an accent and the garbage widgets none', function () {
    $html = $this->get(route('catalogue', ['theme' => 'ink']))->assertOk()->getContent();

    expect($html)->toContain('data-accent="yellow" style="--accent: var(--accent-yellow)"')
        ->and(substr_count($html, 'data-accent='))->toBe(1);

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
