<?php

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Data\Enums\WidgetAccent;

it('leaves the colour of each accent to the ink theme', function (WidgetAccent $accent, string $fill) {
    expect($accent->inkFill())->toBe($fill);
})->with([
    'code geel' => [WidgetAccent::Yellow, 'var(--accent-yellow)'],
    'code oranje' => [WidgetAccent::Orange, 'var(--accent-orange)'],
    'code rood' => [WidgetAccent::Red, 'var(--accent-red)'],
    'uv laag' => [WidgetAccent::Green, 'var(--accent-green)'],
    'uv extreem' => [WidgetAccent::Violet, 'var(--accent-violet)'],
]);

it('has no accent for garbage colours', function () {
    expect(WidgetAccent::tryFrom('blue'))->toBeNull();
});

it('follows the UV scale from the index', function (int $index, WidgetAccent $accent) {
    expect(WidgetAccent::fromUvIndex($index))->toBe($accent);
})->with([
    [0, WidgetAccent::Green],
    [1, WidgetAccent::Green],
    [2, WidgetAccent::Green],
    [3, WidgetAccent::Yellow],
    [5, WidgetAccent::Yellow],
    [6, WidgetAccent::Orange],
    [7, WidgetAccent::Orange],
    [8, WidgetAccent::Red],
    [10, WidgetAccent::Red],
    [11, WidgetAccent::Violet],
    [14, WidgetAccent::Violet],
]);

it('follows the European Air Quality Index, with fair and moderate both yellow', function (int $index, WidgetAccent $accent) {
    expect(WidgetAccent::fromAirQualityIndex($index))->toBe($accent);
})->with([
    [0, WidgetAccent::Green],
    [20, WidgetAccent::Green],
    [21, WidgetAccent::Yellow],
    [40, WidgetAccent::Yellow],
    [60, WidgetAccent::Yellow],
    [61, WidgetAccent::Orange],
    [80, WidgetAccent::Orange],
    [81, WidgetAccent::Red],
    [100, WidgetAccent::Red],
    [101, WidgetAccent::Violet],
]);

it('follows the pollen level in the colours of the KMI', function (PollenLevel $level, WidgetAccent $accent) {
    expect(WidgetAccent::fromPollenLevel($level))->toBe($accent);
})->with([
    [PollenLevel::Low, WidgetAccent::Yellow],
    [PollenLevel::Moderate, WidgetAccent::Orange],
    [PollenLevel::High, WidgetAccent::Red],
    [PollenLevel::VeryHigh, WidgetAccent::Violet],
]);
