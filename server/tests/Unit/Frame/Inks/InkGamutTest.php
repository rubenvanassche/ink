<?php

use App\Frame\Inks\Colour;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkGamut;
use App\Frame\Inks\InkPalette;

function measuredGamut(): InkGamut
{
    return new InkGamut(InkPalette::measured()->adaptedToWhite());
}

it('contains every ink and every mix of inks', function () {
    $gamut = measuredGamut();
    $inks = $gamut->inks->linear;
    $red = $inks[Ink::Red->index()];
    $white = $inks[Ink::White->index()];

    foreach ($inks as $ink) {
        expect($gamut->contains($ink))->toBeTrue();
    }

    expect($gamut->contains([($red[0] + $white[0]) / 2, ($red[1] + $white[1]) / 2, ($red[2] + $white[2]) / 2]))->toBeTrue();
});

it('does not contain screen colours the inks cannot mix', function () {
    expect(measuredGamut()->contains([1.0, 0.0, 0.0]))->toBeFalse()
        ->and(measuredGamut()->contains([0.0, 0.0, 0.0]))->toBeFalse();
});

it('has the black and the white ink at the ends of its grey', function () {
    $gamut = measuredGamut();

    expect($gamut->neutral(0.0))->toEqual($gamut->inks->oklab[Ink::Black->index()])
        ->and($gamut->neutral(1.0)[0])->toEqualWithDelta(1.0, 1e-6);
});

it('leaves a colour the inks can mix alone', function () {
    $gamut = measuredGamut();
    [$lightness, $a, $b] = $gamut->neutral(0.5);

    $fitted = Colour::linearToOklab(...$gamut->fit(0.5, 0.02, 0.01));

    expect($fitted[0])->toEqualWithDelta($lightness, 1e-6)
        ->and($fitted[1])->toEqualWithDelta($a + 0.02, 1e-6)
        ->and($fitted[2])->toEqualWithDelta($b + 0.01, 1e-6);
});

it('takes chroma from a colour the inks cannot mix but keeps its hue', function (float $hue) {
    $gamut = measuredGamut();
    $a = 0.3 * cos(deg2rad($hue));
    $b = 0.3 * sin(deg2rad($hue));

    $fitted = $gamut->fit(0.4, $a, $b);
    [, $fittedA, $fittedB] = Colour::linearToOklab(...$fitted);
    [, $greyA, $greyB] = $gamut->neutral(0.4);

    expect($gamut->contains($fitted))->toBeTrue()
        ->and(hypot($fittedA - $greyA, $fittedB - $greyB))->toBeGreaterThan(0.02)->toBeLessThan(0.3)
        ->and(rad2deg(atan2($fittedB - $greyB, $fittedA - $greyA)))->toEqualWithDelta($hue, 4.0);
})->with([20.0, 60.0, 100.0, 140.0, -100.0]);
