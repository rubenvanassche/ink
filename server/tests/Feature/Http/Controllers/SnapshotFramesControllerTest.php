<?php

use App\Frame\Data\Enums\Layer;
use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Data\Enums\Theme;
use App\Frame\Data\Enums\WidgetAccent;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\EventData;
use App\Frame\Data\RenderSettingsData;
use App\Frame\Data\WidgetData;
use Illuminate\Support\Facades\Blade;

/** @param array<int, WidgetData> $widgets */
beforeEach(function () {
    fakeFramesDisk();
});

function accentWidgetsPage(array $widgets): string
{
    return Blade::render(
        '<x-frame.page :settings="$settings">@foreach($widgets as $widget)<x-frame.widget :widget="$widget" />@endforeach</x-frame.page>',
        ['settings' => new RenderSettingsData(Theme::Ink, Layer::Full), 'widgets' => $widgets],
    );
}

it('renders every scenario in both themes and both layers', function (string $theme, string $layer) {
    foreach (scenarioSlugs() as $slug) {
        $response = $this->get(frameUrl($slug, ['theme' => $theme, 'layer' => $layer]))
            ->assertOk()
            ->assertSee("data-theme=\"{$theme}\"", false);

        $layer === 'interface'
            ? $response->assertDontSee('<img', false)
            : $response->assertSee('<img', false);
    }
})->with(['screen', 'ink'])->with(['full', 'interface']);

it('draws the weekend as dots and the past day numbers as a pattern in the ink theme', function () {
    $this->get(frameUrl('2027-10-25_1700_halloween-afval', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee('[data-theme=ink] .we {', false)
        ->assertSee('[data-theme=ink] .p .n { background: var(--pattern-checker);', false)
        ->assertDontSee('data-scheme', false)
        ->assertSee('class="w wd dc"', false);
});
it('gives the warning, UV, air quality and pollen widgets an accent and the garbage widgets none', function () {
    $html = accentWidgetsPage([
        new WidgetData(icon: 'warning', title: 'Opgelet', layout: WidgetLayout::Text, value: 'Code geel', accent: WidgetAccent::Yellow),
        new WidgetData(icon: 'sunglasses', title: 'Zonkracht', layout: WidgetLayout::Value, uvIndex: 4),
        new WidgetData(icon: 'air', title: 'Lucht', layout: WidgetLayout::Text, value: 'Matig', airQualityIndex: 50),
        new WidgetData(icon: 'pollen', title: 'Pollen', layout: WidgetLayout::Text, value: 'Gras: laag', pollenLevel: PollenLevel::Low),
    ]);

    expect($html)->toContain('data-accent="yellow" style="--accent: var(--accent-yellow)"')
        ->and(substr_count($html, 'data-accent='))->toBe(4);

    $html = $this->get(frameUrl('2027-10-25_1700_halloween-afval', ['theme' => 'ink']))->assertOk()->getContent();

    expect($html)->not->toContain('data-accent=')
        ->and($html)->toContain('<div class="bars">');
});
it('colours the warning triangle per code', function () {
    $html = accentWidgetsPage(collect(WidgetAccent::cases())
        ->map(fn (WidgetAccent $accent) => new WidgetData(icon: 'warning', title: 'Opgelet', layout: WidgetLayout::Text, value: "Code {$accent->value}", accent: $accent))
        ->all());

    expect($html)->toContain('data-accent="yellow" style="--accent: var(--accent-yellow)"')
        ->toContain('data-accent="orange" style="--accent: var(--accent-orange)"')
        ->toContain('data-accent="red" style="--accent: var(--accent-red)"')
        ->toContain('--accent-orange: var(--mix-light-orange-fill);');
});
it('colours the lenses of the UV widget on the whole UV scale', function () {
    $html = accentWidgetsPage(array_map(
        fn (int $index) => new WidgetData(icon: 'sunglasses', title: 'Zonkracht', layout: WidgetLayout::Value, uvIndex: $index),
        [1, 4, 6, 9, 11],
    ));

    foreach (['green', 'yellow', 'orange', 'red', 'violet'] as $accent) {
        expect($html)->toContain("data-accent=\"{$accent}\" style=\"--accent: var(--accent-{$accent})\"");
    }

    expect($html)->toContain('--accent-violet: var(--mix-violet-fill);');
});
it('shows the removed sub lines nowhere', function () {
    $pages = [
        $this->get(frameUrl('2027-10-25_1700_halloween-afval', ['theme' => 'ink']))->getContent(),
        $this->get(frameUrl('2027-02-07_1000_gewone-dag', ['theme' => 'ink']))->getContent(),
    ];

    foreach ($pages as $html) {
        expect($html)->not->toContain('smeren vandaag')
            ->and($html)->not->toContain('vanavond buiten')
            ->and($html)->not->toContain('opladen aub')
            ->and($html)->not->toContain('<span class="wu">vandaag</span>');
    }
});

it('draws the sun widget on the pixel grid with the times below', function () {
    $this->get(frameUrl('2027-02-07_1000_gewone-dag', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee('<svg class="wsun" width="170" height="56" viewBox="0 0 170 56" shape-rendering="crispEdges"', false)
        ->assertSee('<path class="sun"', false)
        ->assertSee('08:14 – 17:42');

    $this->get(frameUrl('2027-01-14_0700_sneeuw', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee('class="wsun"', false)
        ->assertDontSee('<path class="sun"', false);
});

it('defines every mix that the scenarios use', function () {
    $pages = collect(scenarioSlugs())->map(fn (string $slug) => $this->get(frameUrl($slug, ['theme' => 'ink']))->getContent());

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
    $this->get(frameUrl('2027-10-25_1700_halloween-afval', ['theme' => 'ink']))
        ->assertOk()
        ->assertSee('--mix-orange-fill: url(#mix-orange);', false)
        ->assertSee('--mix-light-blue: url("data:image/svg+xml,', false)
        ->assertSee('<pattern id="mix-orange"', false);
});

it('rejects invalid parameters', function (array $query) {
    $this->getJson(frameUrl('2027-02-07_1000_gewone-dag', $query))->assertUnprocessable();
})->with([
    'unknown theme' => [['theme' => 'neon']],
    'unknown layer' => [['layer' => 'photo']],
]);

it('renders the snapshot stored in a render folder', function () {
    $snapshot = scenario('2027-02-07_1000_gewone-dag');
    $snapshot->days[3]->events = [new EventData('Uitgevonden afspraak', null, false)];

    $this->get(frameUrl($snapshot, ['theme' => 'ink', 'layer' => 'interface']))
        ->assertOk()
        ->assertSee('Uitgevonden afspraak')
        ->assertSee('Bijgewerkt zo 7 feb · 10u')
        ->assertDontSee('<img', false);
});

it('returns not found without a snapshot', function () {
    $this->get(route('snapshots.show', ['path' => 'device/2027-02-07/1000']))->assertNotFound();
});

it('refuses a path outside the frames disk', function () {
    $this->get('/snapshots/../../.env')->assertNotFound();
});

it('places the photo of the screen theme by its crop', function () {
    $frame = scenario('2027-02-07_1000_gewone-dag');
    $frame->photo = 'people/portrait-woman-full-length-field.jpg';

    $this->get(frameUrl($frame, ['theme' => 'screen', 'layer' => 'full']))
        ->assertOk()
        ->assertSee('style="object-fit: fill; left: 0%; top: -64.457%; width: 100%; height: 260.87%"', false);
});
