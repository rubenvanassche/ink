<?php

use App\Frame\Actions\DitherPhotoAction;
use App\Frame\Inks\Colour;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkPalette;

/** @param callable(int $x, int $y): array{0: int, 1: int, 2: int} $colourAt */
function writeTestPhoto(int $width, int $height, callable $colourAt, string $extension = 'png'): string
{
    $image = imagecreatetruecolor($width, $height);

    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            imagesetpixel($image, $x, $y, imagecolorallocate($image, ...$colourAt($x, $y)));
        }
    }

    $path = sys_get_temp_dir().'/'.uniqid('dither-test-').".{$extension}";

    $extension === 'jpg'
        ? imagejpeg($image, $path, 95)
        : imagepng($image, $path);

    return $path;
}

function inkShare(string $pixels, Ink $ink): float
{
    return substr_count($pixels, chr($ink->index())) / strlen($pixels);
}

/** @return array{0: float, 1: float, 2: float} Oklab of the average of the dots, as the eye sees them next to the white ink */
function averageColour(string $pixels): array
{
    $inks = InkPalette::measured()->adaptedToWhite()->linear;
    $sum = [0.0, 0.0, 0.0];

    foreach (count_chars($pixels, 1) as $ink => $count) {
        foreach ([0, 1, 2] as $channel) {
            $sum[$channel] += $inks[$ink][$channel] * $count / strlen($pixels);
        }
    }

    return Colour::linearToOklab(...$sum);
}

function ditherPatch(array $colour): string
{
    return app(DitherPhotoAction::class)->execute(writeTestPhoto(120, 80, fn () => $colour), 120, 80)->pixels;
}

afterEach(function () {
    array_map('unlink', glob(sys_get_temp_dir().'/dither-test-*'));
});

it('returns an ink map of the requested size with only the six inks', function () {
    $path = writeTestPhoto(160, 90, fn (int $x, int $y) => [$x, $y * 2, 255 - $x], 'jpg');

    $map = app(DitherPhotoAction::class)->execute($path, 120, 80);

    expect($map->width)->toBe(120)
        ->and($map->height)->toBe(80)
        ->and(strlen($map->pixels))->toBe(120 * 80)
        ->and(strspn($map->pixels, "\x00\x01\x02\x03\x04\x05"))->toBe(120 * 80);
});

it('dithers pure white to white ink', function () {
    $map = app(DitherPhotoAction::class)->execute(writeTestPhoto(60, 40, fn () => [255, 255, 255]), 60, 40);

    expect(inkShare($map->pixels, Ink::White))->toBeGreaterThan(0.98);
});

it('dithers pure black to black ink', function () {
    $map = app(DitherPhotoAction::class)->execute(writeTestPhoto(60, 40, fn () => [0, 0, 0]), 60, 40);

    expect(inkShare($map->pixels, Ink::Black))->toBeGreaterThan(0.98);
});

it('mixes a mid grey that looks neutral and lifts it', function () {
    [$lightness, $a, $b] = averageColour(ditherPatch([128, 128, 128]));

    expect($lightness)->toBeBetween(0.7, 0.85)
        ->and(hypot($a, $b))->toBeLessThan(0.01);
});

it('mixes medium skin from white, red and yellow without green or blue dots', function () {
    $pixels = ditherPatch([162, 124, 107]);
    [$lightness, $a, $b] = averageColour($pixels);

    expect(inkShare($pixels, Ink::Green))->toBe(0.0)
        ->and(inkShare($pixels, Ink::Blue))->toBe(0.0)
        ->and(inkShare($pixels, Ink::Black))->toBeLessThan(0.05)
        ->and($lightness)->toBeGreaterThan(0.75)
        ->and(rad2deg(atan2($b, $a)))->toBeBetween(35.0, 50.0);
});

it('keeps a meadow green green and free of red dots', function () {
    $pixels = ditherPatch([116, 142, 94]);
    [, $a, $b] = averageColour($pixels);

    expect(inkShare($pixels, Ink::Red))->toBe(0.0)
        ->and(hypot($a, $b))->toBeGreaterThan(0.05)
        ->and(rad2deg(atan2($b, $a)))->toBeBetween(120.0, 145.0);
});

it('keeps shadows dark', function () {
    [$lightness] = averageColour(ditherPatch([40, 40, 40]));

    expect($lightness)->toBeLessThan(0.5);
});

it('keeps a saturated red red instead of mixing in blue', function () {
    $pixels = ditherPatch([255, 0, 0]);

    expect(inkShare($pixels, Ink::Red))->toBeGreaterThan(0.8)
        ->and(inkShare($pixels, Ink::Blue))->toBeLessThan(0.02);
});

it('keeps a bright red shirt red', function () {
    $pixels = ditherPatch([248, 69, 99]);
    [, $a, $b] = averageColour($pixels);

    expect(inkShare($pixels, Ink::Red))->toBeGreaterThan(0.6)
        ->and(rad2deg(atan2($b, $a)))->toBeBetween(0.0, 30.0);
});

it('keeps a light grey neutral and free of yellow', function () {
    $pixels = ditherPatch([200, 200, 200]);
    [, $a, $b] = averageColour($pixels);

    expect(inkShare($pixels, Ink::Yellow))->toBeLessThan(0.01)
        ->and(hypot($a, $b))->toBeLessThan(0.01);
});

it('keeps the hue of skin', function () {
    [, $a, $b] = averageColour(ditherPatch([227, 171, 155]));

    expect(rad2deg(atan2($b, $a)))->toBeBetween(25.0, 45.0);
});

it('keeps dark brown warm although the black ink is bluish', function () {
    $pixels = ditherPatch([90, 55, 40]);
    [, $a] = averageColour($pixels);

    expect($a)->toBeGreaterThan(0.02)
        ->and(inkShare($pixels, Ink::Blue))->toBeLessThan(0.02);
});

it('rolls off highlights instead of clipping them to white', function () {
    $pixels = ditherPatch([245, 245, 245]);

    expect(inkShare($pixels, Ink::White))->toBeGreaterThan(0.85)->toBeLessThan(0.99);
});

it('crops the centre like object-fit cover', function () {
    $path = writeTestPhoto(300, 100, fn (int $x) => $x >= 100 && $x < 200 ? [255, 255, 255] : [0, 0, 0]);

    $map = app(DitherPhotoAction::class)->execute($path, 50, 50);

    expect(inkShare($map->pixels, Ink::White))->toBeGreaterThan(0.95);
});

it('shows the given crop instead of the centre', function () {
    $path = writeTestPhoto(300, 100, fn (int $x) => $x >= 200 ? [255, 255, 255] : [0, 0, 0]);

    $map = app(DitherPhotoAction::class)->execute($path, 50, 50, ['x' => 200, 'y' => 0, 'width' => 100, 'height' => 100]);

    expect(inkShare($map->pixels, Ink::White))->toBeGreaterThan(0.95);
});

it('keeps a crop that reaches past the edge inside the photo', function () {
    $path = writeTestPhoto(300, 100, fn (int $x) => $x >= 200 ? [255, 255, 255] : [0, 0, 0]);

    $map = app(DitherPhotoAction::class)->execute($path, 50, 50, ['x' => 260, 'y' => 30, 'width' => 100, 'height' => 100]);

    expect(inkShare($map->pixels, Ink::White))->toBeGreaterThan(0.95);
});

it('scales up a photo smaller than the requested size', function () {
    $path = writeTestPhoto(20, 10, fn () => [255, 255, 255]);

    $map = app(DitherPhotoAction::class)->execute($path, 100, 100);

    expect(strlen($map->pixels))->toBe(100 * 100)
        ->and(inkShare($map->pixels, Ink::White))->toBeGreaterThan(0.98);
});

it('fails on a file that is not an image', function () {
    app(DitherPhotoAction::class)->execute(__FILE__, 10, 10);
})->throws(RuntimeException::class);
