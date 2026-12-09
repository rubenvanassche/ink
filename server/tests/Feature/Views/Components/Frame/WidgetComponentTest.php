<?php

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetData;
use Illuminate\Support\Facades\Blade;

it('renders every name of a lines widget in its own element for the fit rule of the names', function () {
    $html = Blade::render('<x-frame.widget :widget="$widget" />', ['widget' => new WidgetData(
        icon: 'cart',
        title: 'Boodschappen',
        layout: WidgetLayout::Lines,
        lines: ['Glutenvrije havermout', 'Kaas & <b>brood</b>'],
    )]);

    expect($html)->toContain('<span class="wv2 lines" data-fit-names><span>Glutenvrije havermout</span><span>Kaas &amp; &lt;b&gt;brood&lt;/b&gt;</span></span>')
        ->not->toContain('<br>');
});
