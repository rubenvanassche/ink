<?php

use App\Frame\Inks\Colour;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkGamut;
use App\Frame\Inks\InkPalette;
use App\Frame\Inks\OpposedInkRule;

function opposedInkRule(): OpposedInkRule
{
    return new OpposedInkRule(new InkGamut(InkPalette::measured()->adaptedToWhite()), oppositeHueAngle: 90.0, minimumChroma: 0.02);
}

/** @return array<int, string> */
function inkNames(array $indices): array
{
    return array_map(fn (int $index) => Ink::fromIndex($index)->configKey(), $indices);
}

/**
 * @param  array<string, float>  $shares  ink config key => share of the mix
 * @return array{0: float, 1: float, 2: float}
 */
function mixOfInks(array $shares): array
{
    $linear = InkPalette::measured()->adaptedToWhite()->linear;
    $mix = [0.0, 0.0, 0.0];

    foreach ($shares as $ink => $share) {
        foreach ([0, 1, 2] as $channel) {
            $mix[$channel] += $share * $linear[Ink::fromConfigKey($ink)->index()][$channel];
        }
    }

    return $mix;
}

it('keeps green and blue out of skin', function () {
    $skin = mixOfInks(['white' => 0.45, 'red' => 0.45, 'yellow' => 0.1]);

    expect(inkNames(opposedInkRule()->inksFor($skin)))->toBe(['white', 'black', 'red', 'yellow']);
});

it('keeps red and blue out of a meadow green', function () {
    $meadow = mixOfInks(['white' => 0.1, 'yellow' => 0.15, 'green' => 0.75]);

    expect(inkNames(opposedInkRule()->inksFor($meadow)))->toBe(['white', 'black', 'yellow', 'green']);
});

it('lets a grey use every ink', function () {
    $grey = Colour::oklabToLinear(0.7, 0.0, 0.0);

    expect(opposedInkRule()->inksFor($grey))->toHaveCount(6);
});

it('keeps every ink when the remaining inks cannot mix the colour', function () {
    $mix = mixOfInks(['white' => 0.16, 'black' => 0.24, 'red' => 0.38, 'yellow' => 0.01, 'blue' => 0.07, 'green' => 0.14]);

    expect(opposedInkRule()->inksFor($mix))->toHaveCount(6);
});

it('takes the hue from the offset to the panel grey when it is given, so a dark brown is not blue', function () {
    $nearBlack = mixOfInks(['black' => 0.95, 'white' => 0.05]);

    expect(inkNames(opposedInkRule()->inksFor($nearBlack)))->toBe(['white', 'black', 'blue'])
        ->and(inkNames(opposedInkRule()->inksFor($nearBlack, [0.03, 0.03])))->toBe(['white', 'black', 'red', 'yellow'])
        ->and(opposedInkRule()->inksFor($nearBlack, [0.005, 0.0]))->toHaveCount(6);
});
