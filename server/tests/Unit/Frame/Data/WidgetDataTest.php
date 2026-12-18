<?php

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Data\Enums\WidgetAccent;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetData;

it('shows the UV index as the value in the colour of its level', function () {
    $widget = WidgetData::from(['icon' => 'sunglasses', 'title' => 'Zonkracht', 'layout' => 'value', 'uvIndex' => 9]);

    expect($widget->layout)->toBe(WidgetLayout::Value)
        ->and($widget->value)->toBe('9')
        ->and($widget->accent)->toBe(WidgetAccent::Red);
});

it('colours the icon by the air quality index and keeps the written value', function () {
    $widget = WidgetData::from(['icon' => 'air', 'title' => 'Lucht', 'layout' => 'text', 'value' => 'Slecht', 'airQualityIndex' => 70]);

    expect($widget->value)->toBe('Slecht')
        ->and($widget->accent)->toBe(WidgetAccent::Orange);
});

it('colours the icon by the pollen level', function () {
    $widget = WidgetData::from(['icon' => 'pollen', 'title' => 'Pollen', 'layout' => 'text', 'value' => 'Gras: zeer hoog', 'pollenLevel' => 'zeer hoog']);

    expect($widget->pollenLevel)->toBe(PollenLevel::VeryHigh)
        ->and($widget->accent)->toBe(WidgetAccent::Violet);
});

it('leaves widgets without a UV index alone', function () {
    $widget = WidgetData::from(['icon' => 'trash', 'title' => 'Afval', 'layout' => 'text', 'value' => 'PMD']);

    expect($widget->value)->toBe('PMD')
        ->and($widget->accent)->toBeNull();
});
