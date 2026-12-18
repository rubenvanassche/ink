<?php

use App\Frame\Actions\ChooseInkMixAction;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMix;
use App\Frame\Inks\InkPalette;

it('finds the mix whose average is the target', function () {
    $palette = InkPalette::canonical();
    $target = (new InkMix(Ink::White, Ink::Blue, 6))->hex($palette);

    $mix = app(ChooseInkMixAction::class)->execute($target, $palette);

    expect([$mix->base, $mix->over, $mix->level])->toBe([Ink::White, Ink::Blue, 6]);
});

it('only looks at the given pairs', function () {
    $mix = app(ChooseInkMixAction::class)->execute('#808080', InkPalette::canonical(), [[Ink::Red, Ink::Green]]);

    expect([$mix->base, $mix->over])->toBe([Ink::Red, Ink::Green]);
});

it('only picks even levels', function () {
    $palette = InkPalette::canonical();
    $target = (new InkMix(Ink::White, Ink::Black, 7))->hex($palette);

    expect(app(ChooseInkMixAction::class)->execute($target, $palette, [[Ink::White, Ink::Black]])->level)->toBeIn([6, 8]);
});

it('compares colours relative to the white ink', function () {
    config(['inks.palette.white' => '#808080', 'inks.palette.black' => '#000000']);

    $mix = app(ChooseInkMixAction::class)->execute('#FFFFFF', InkPalette::measured(), [[Ink::Black, Ink::White]]);

    expect($mix->level)->toBe(14);
});

it('mixes pumpkin orange from red with a quarter of yellow on the measured palette', function () {
    $mix = app(ChooseInkMixAction::class)->execute('#E8842A', InkPalette::measured());

    expect([$mix->base, $mix->over, $mix->level])->toBe([Ink::Red, Ink::Yellow, 4]);
});

it('has the best level for its pair in every configured named mix', function () {
    $chooseInkMix = app(ChooseInkMixAction::class);

    foreach (config('inks.mixes') as $name => $config) {
        $configured = InkMix::fromConfig($config);

        $best = $chooseInkMix->execute($config['target'], InkPalette::measured(), [[$configured->base, $configured->over]]);

        expect($best->level)->toBe($configured->level, "Mix `{$name}` should have level {$best->level}.");
    }
});
