<?php

use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMix;
use App\Frame\Inks\InkPalette;

it('puts the second ink on exactly level of the 16 tile pixels', function (int $level) {
    $tile = (new InkMix(Ink::Red, Ink::Yellow, $level))->tile();

    $yellow = collect($tile)->flatten()->filter(fn (Ink $ink) => $ink === Ink::Yellow)->count();

    expect($tile)->toHaveCount(4)->each->toHaveCount(4)
        ->and($yellow)->toBe($level);
})->with(range(0, 16));

it('adds pixels to a level without moving the pixels of lower levels', function () {
    for ($level = 1; $level <= 16; $level++) {
        $lower = new InkMix(Ink::White, Ink::Black, $level - 1);
        $higher = new InkMix(Ink::White, Ink::Black, $level);

        for ($i = 0; $i < 16; $i++) {
            if ($lower->inkAt($i % 4, intdiv($i, 4)) === Ink::Black) {
                expect($higher->inkAt($i % 4, intdiv($i, 4)))->toBe(Ink::Black);
            }
        }
    }
});

it('is the 1 pixel checker at 8 of 16', function () {
    $mix = new InkMix(Ink::White, Ink::Blue, 8);

    for ($y = 0; $y < 8; $y++) {
        for ($x = 0; $x < 8; $x++) {
            expect($mix->inkAt($x, $y))->toBe(($x + $y) % 2 === 0 ? Ink::Blue : Ink::White);
        }
    }
});

it('spreads a quarter evenly over the tile', function () {
    $mix = new InkMix(Ink::Red, Ink::Yellow, 4);

    expect($mix->inkAt(0, 0))->toBe(Ink::Yellow)
        ->and($mix->inkAt(2, 0))->toBe(Ink::Yellow)
        ->and($mix->inkAt(0, 2))->toBe(Ink::Yellow)
        ->and($mix->inkAt(2, 2))->toBe(Ink::Yellow)
        ->and($mix->inkAt(1, 0))->toBe(Ink::Red)
        ->and($mix->inkAt(1, 1))->toBe(Ink::Red);
});

it('repeats every 4 pixels, also for page coordinates', function () {
    $mix = new InkMix(Ink::Red, Ink::Blue, 6);

    expect($mix->inkAt(1203, 742))->toBe($mix->inkAt(3, 2));
});

it('averages the inks in linear light', function () {
    $palette = InkPalette::canonical();

    expect((new InkMix(Ink::White, Ink::Black, 8))->linear($palette))->toBe([0.5, 0.5, 0.5])
        ->and((new InkMix(Ink::White, Ink::Black, 8))->hex($palette))->toBe('#BCBCBC')
        ->and((new InkMix(Ink::Red, Ink::Yellow, 4))->linear($palette))->toBe([1.0, 0.25, 0.0]);
});

it('draws the tile as a 4 by 4 SVG in canonical ink colours', function () {
    $mix = new InkMix(Ink::Red, Ink::Yellow, 4);

    expect($mix->svg())->toContain("width='4' height='4'")
        ->toContain("<rect width='4' height='4' fill='#FF0000'/>")
        ->and(substr_count($mix->svg(), "fill='#FFFF00'"))->toBe(4)
        ->and($mix->cssBackground())->toStartWith('url("data:image/svg+xml,')->toEndWith(' 0 0 / 4px 4px repeat fixed')
        ->and($mix->svgPattern('mix-orange'))->toStartWith('<pattern id="mix-orange" width="4" height="4" patternUnits="userSpaceOnUse"')
        ->not->toContain("'");
});

it('reads a mix from config', function () {
    $mix = InkMix::fromConfig(['inks' => ['white', 'green'], 'level' => 10]);

    expect($mix->base)->toBe(Ink::White)
        ->and($mix->over)->toBe(Ink::Green)
        ->and($mix->level)->toBe(10);
});

it('refuses a level outside 0 to 16', function () {
    new InkMix(Ink::White, Ink::Black, 17);
})->throws(InvalidArgumentException::class);
