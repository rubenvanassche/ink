<?php

use App\Frame\Data\Enums\WidgetAccent;

it('leaves the colour of each warning code to the ink theme', function (WidgetAccent $accent, string $fill) {
    expect($accent->inkFill())->toBe($fill);
})->with([
    'code geel' => [WidgetAccent::Yellow, 'var(--accent-yellow)'],
    'code oranje' => [WidgetAccent::Orange, 'var(--accent-orange)'],
    'code rood' => [WidgetAccent::Red, 'var(--accent-red)'],
]);

it('has no accent for garbage colours', function () {
    expect(WidgetAccent::tryFrom('blue'))->toBeNull();
});
