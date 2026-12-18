<?php

use App\Frame\Data\DateCardData;
use App\Frame\DateCards\PixelCanvas;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

it('renders an ordinary day without a drawing', function () {
    $html = Blade::render('<x-frame.date-card :card="$card" />', ['card' => new DateCardData('Zondag', '7', 'februari', null)]);

    expect($html)->toContain('<div class="w wd"><span class="dd">Zondag</span>')
        ->not->toContain('<svg');
});

it('renders a drawing for both themes with the card colour of each', function () {
    $html = Blade::render('<x-frame.date-card :card="$card" />', ['card' => new DateCardData('Zaterdag', '1', 'mei', '1-mei')]);

    expect($html)->toContain('class="w wd dc"')
        ->toContain('--dc-screen: '.PixelCanvas::screenColour('red').'; --dc-ink: #FF0000;')
        ->toContain('<g class="dc-screen">')
        ->toContain('<g class="dc-ink">')
        ->toContain('shape-rendering="crispEdges"');
});

it('turns the text black on the yellow band of the flag', function () {
    $html = Blade::render('<x-frame.date-card :card="$card" />', ['card' => new DateCardData('Woensdag', '21', 'juli', '21-juli')]);

    expect($html)->toContain('style="clip-path: inset(0 65px 0 65px)"')
        ->and(substr_count($html, '<span class="dn'))->toBe(2);
});

it('refuses a decoration without a drawing', function () {
    Blade::render('<x-frame.date-card :card="$card" />', ['card' => new DateCardData('Zondag', '7', 'februari', 'onbekend')]);
})->throws(ViewException::class, 'onbekend');
