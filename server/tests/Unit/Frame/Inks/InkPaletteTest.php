<?php

use App\Frame\Inks\Ink;
use App\Frame\Inks\InkPalette;

it('scales the measured palette so that the white ink becomes screen white', function () {
    config(['inks.palette' => [
        'white' => '#B9C7C9',
        'black' => '#1F2226',
        'red' => '#62201E',
        'yellow' => '#C1BB1E',
        'blue' => '#233F8E',
        'green' => '#35563A',
    ]]);

    $adapted = InkPalette::measured()->adaptedToWhite();

    expect($adapted->srgb[Ink::White->index()])->toBe([255, 255, 255])
        ->and($adapted->srgb[Ink::Black->index()])->toBe([47, 47, 51])
        ->and($adapted->srgb[Ink::Yellow->index()])->toBe([255, 240, 41]);
});

it('keeps every channel within the screen range', function () {
    config(['inks.palette.white' => '#808080', 'inks.palette.yellow' => '#F0F000']);

    expect(InkPalette::measured()->adaptedToWhite()->srgb[Ink::Yellow->index()])->toBe([255, 255, 0]);
});

it('keeps the exact linear value of an ink that is brighter than the white ink in one channel', function () {
    config(['inks.palette.white' => '#C0C0C5', 'inks.palette.yellow' => '#CFBF21']);

    $adapted = InkPalette::measured()->adaptedToWhite();

    expect($adapted->srgb[Ink::Yellow->index()][0])->toBe(255)
        ->and($adapted->linear[Ink::Yellow->index()][0])->toBeGreaterThan(1.1);
});

it('keeps only the chosen inks under their own index', function () {
    $palette = InkPalette::measured()->adaptedToWhite();

    $only = $palette->only([Ink::White->index(), Ink::Red->index()]);

    expect(array_keys($only->linear))->toBe([Ink::White->index(), Ink::Red->index()])
        ->and($only->linear[Ink::Red->index()])->toBe($palette->linear[Ink::Red->index()]);
});
