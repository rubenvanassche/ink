<?php

use App\Frame\Inks\Colour;
use App\Frame\Inks\WhiteBalance;

/** @param array{0: int, 1: int, 2: int} $colour */
function flatImage(array $colour, int $width = 80, int $height = 60): GdImage
{
    $image = imagecreatetruecolor($width, $height);

    imagefill($image, 0, 0, imagecolorallocate($image, ...$colour));

    return $image;
}

/** @param array{0: int, 1: int, 2: int} $colour */
function balancedChroma(WhiteBalance $balance, array $colour): float
{
    [, $a, $b] = $balance->apply(array_map(fn (int $channel) => Colour::srgbToLinear($channel), $colour));

    return hypot($a, $b);
}

function whiteBalanceSettings(float $strength, float $maxShift = 0.02, bool $keepsSkin = true): array
{
    return ['white_balance' => $strength, 'white_balance_max_shift' => $maxShift, 'white_balance_keeps_skin' => $keepsSkin];
}

it('changes nothing when it is off', function () {
    $balance = WhiteBalance::measure(flatImage([214, 205, 180]), [], whiteBalanceSettings(0.0));

    expect($balance->gains)->toBe([1.0, 1.0, 1.0]);
});

it('changes nothing in a grey photo', function () {
    $balance = WhiteBalance::measure(flatImage([180, 180, 180]), [], whiteBalanceSettings(1.0));

    expect(balancedChroma($balance, [180, 180, 180]))->toBeLessThan(0.002);
});

it('moves a cream wall towards grey by the share it is given, at most by the maximum shift', function () {
    $cream = [214, 205, 180];
    $before = balancedChroma(new WhiteBalance, $cream);

    $half = balancedChroma(WhiteBalance::measure(flatImage($cream), [], whiteBalanceSettings(0.5, 0.1)), $cream);
    $capped = balancedChroma(WhiteBalance::measure(flatImage($cream), [], whiteBalanceSettings(1.0, 0.01)), $cream);

    expect($half)->toBeGreaterThan(0.4 * $before)->toBeLessThan(0.6 * $before)
        ->and($before - $capped)->toBeLessThan(0.0105)->toBeGreaterThan(0.009);
});

it('does not count the faces as a cast', function () {
    $image = flatImage([214, 205, 180]);

    expect(WhiteBalance::measure($image, [[0, 0, 80, 60]], whiteBalanceSettings(1.0))->gains)->toBe([1.0, 1.0, 1.0]);
});

it('does not count skin as a cast, also outside the faces', function () {
    expect(WhiteBalance::measure(flatImage([227, 171, 155]), [], whiteBalanceSettings(1.0))->gains)->toBe([1.0, 1.0, 1.0]);
});

it('keeps the colour of skin when it is asked to', function () {
    $image = flatImage([214, 205, 180]);
    $skin = [Colour::srgbToLinear(200), Colour::srgbToLinear(150), Colour::srgbToLinear(130)];

    $keeping = WhiteBalance::measure($image, [], whiteBalanceSettings(1.0, 0.05));
    $notKeeping = WhiteBalance::measure($image, [], whiteBalanceSettings(1.0, 0.05, keepsSkin: false));

    expect($keeping->apply($skin))->toEqualWithDelta(Colour::linearToOklab(...$skin), 1e-9)
        ->and($notKeeping->apply($skin))->not->toEqualWithDelta(Colour::linearToOklab(...$skin), 0.005);
});
