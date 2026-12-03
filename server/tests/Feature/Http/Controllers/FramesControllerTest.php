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

it('uses the owner\'s choices as defaults for weekend, purple and light card colours', function () {
    expect(config('frame.ink_theme.options.weekend.default'))->toBe('dots_dense')
        ->and(config('frame.ink_theme.options.purple.default'))->toBe('yellow_outline')
        ->and(config('frame.ink_theme.options.card_light.default'))->toBe('blue_checker');
});

it('leaves pumpkins yellow and widgets without accents by default', function () {
    expect(config('frame.ink_theme.options.pumpkins.default'))->toBe('yellow')
        ->and(array_keys(config('frame.ink_theme.options.pumpkins.choices')))->toBe(['yellow', 'orange', 'light_orange'])
        ->and(config('frame.ink_theme.options.accents.default'))->toBe('none')
        ->and(array_keys(config('frame.ink_theme.options.accents.choices')))->toBe(['none', 'colour']);

    $this->get(route('frames.show', ['scenario' => '2027-10-25_1700_halloween-afval', 'theme' => 'ink']))
        ->assertOk()
        ->assertSee('data-pumpkins="yellow"', false)
        ->assertSee('data-accents="none"', false)
        ->assertSee('fill: var(--pumpkin, var(--deco-yellow))', false)
        ->assertSee('data-accent="blue"', false);
});

it('defines every named mix as a CSS background and an SVG pattern', function () {
    $this->get(route('frames.show', ['scenario' => '2027-10-25_1700_halloween-afval', 'theme' => 'ink', 'options' => ['pumpkins' => 'orange']]))
        ->assertOk()
        ->assertSee('data-pumpkins="orange"', false)
        ->assertSee('--mix-orange-fill: url(#mix-orange);', false)
        ->assertSee('--mix-light-blue: url("data:image/svg+xml,', false)
        ->assertSee('<pattern id="mix-orange"', false);
});

it('renders the accents sample', function () {
    $this->get(route('frames.show', ['scenario' => 'sample-accents', 'theme' => 'ink', 'options' => ['accents' => 'colour']]))
        ->assertOk()
        ->assertSee('data-accent="orange"', false)
        ->assertSee('data-accent="red"', false)
        ->assertSee('Code oranje');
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
    'unknown option' => [['options' => ['colour' => 'red']]],
    'unknown choice' => [['options' => ['grid' => 'thick']]],
    'photo outside the folder' => [['photo' => '../../.env']],
]);

it('renders a preview sample', function () {
    $this->get(route('frames.show', ['scenario' => 'sample-tweelingenstraat', 'theme' => 'ink', 'options' => ['purple' => 'checker']]))
        ->assertOk()
        ->assertSee('data-purple="checker"', false)
        ->assertSee('<span class="bl">Logeren Tweelingenstraat</span>', false);
});

it('returns not found for an unknown scenario', function () {
    $this->get(route('frames.show', ['scenario' => 'does-not-exist']))->assertNotFound();
});
