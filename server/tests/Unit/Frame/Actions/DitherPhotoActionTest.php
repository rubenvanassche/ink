<?php

use App\Frame\Actions\DitherPhotoAction;
use App\Frame\Inks\Colour;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkPalette;
use App\Photos\Faces\Face;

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

/**
 * A flat patch of one colour, dithered with the dither settings changed by `$settings`.
 *
 * @param  array<int, int>  $colour
 * @param  array<string, mixed>  $settings
 */
function ditherPatch(array $colour, array $settings = []): string
{
    return withDitherSettings($settings, fn () => app(DitherPhotoAction::class)->execute(writeTestPhoto(120, 80, fn () => $colour), 120, 80)->pixels);
}

/**
 * The dither settings with the shadow, error and white balance options off.
 *
 * @return array<string, mixed>
 */
function plainDither(): array
{
    return [
        'white_balance' => 0.0,
        'white_balance_keeps_skin' => false,
        'shadow_chroma' => null,
        'opposed_hue_from_grey' => false,
        'error_kept' => 1.0,
        'full_error_between' => [0.0, 1.0],
    ];
}

/** @param array<string, mixed> $settings */
function withDitherSettings(array $settings, Closure $callback): mixed
{
    $kept = config('inks.dither');

    config()->set('inks.dither', [...$kept, ...$settings]);

    try {
        return $callback();
    } finally {
        config()->set('inks.dither', $kept);
    }
}

function colouredInkShare(string $pixels): float
{
    return inkShare($pixels, Ink::Red) + inkShare($pixels, Ink::Yellow) + inkShare($pixels, Ink::Blue) + inkShare($pixels, Ink::Green);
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

it('makes a dark brown shadow calmer with fewer coloured dots than the plain settings', function () {
    $current = ditherPatch([45, 35, 30], plainDither());
    $careful = ditherPatch([45, 35, 30]);

    expect(colouredInkShare($careful))->toBeLessThan(colouredInkShare($current) - 0.05)
        ->and(inkShare($careful, Ink::Black))->toBeGreaterThan(0.9);
});

it('fades colour out of shadows', function () {
    expect(colouredInkShare(ditherPatch([20, 25, 60], [...plainDither(), 'shadow_chroma' => [0.15, 0.4]])))->toBeLessThan(colouredInkShare(ditherPatch([20, 25, 60], plainDither())));
});

it('passes on less error in dark areas, so fewer light dots appear in near black', function () {
    expect(inkShare(ditherPatch([30, 30, 30], plainDither()), Ink::Black))->toBeLessThan(0.98)
        ->and(inkShare(ditherPatch([30, 30, 30], [...plainDither(), 'error_kept' => 0.5, 'full_error_between' => [0.55, 1.0]]), Ink::Black))->toBeGreaterThan(0.99);
});

it('keeps the full error in mid tones, so skin keeps its colour', function () {
    [$lightness, $a, $b] = averageColour(ditherPatch([162, 124, 107], [...plainDither(), 'error_kept' => 0.5, 'full_error_between' => [0.55, 1.0]]));
    [$plainLightness, $plainA, $plainB] = averageColour(ditherPatch([162, 124, 107], plainDither()));

    expect(abs($lightness - $plainLightness))->toBeLessThan(0.005)
        ->and(abs(rad2deg(atan2($b, $a) - atan2($plainB, $plainA))))->toBeLessThan(1.0);
});

it('takes part of a warm cast out of a cream wall', function () {
    $current = ditherPatch([214, 205, 180], plainDither());
    $careful = ditherPatch([214, 205, 180]);
    $stronger = ditherPatch([214, 205, 180], ['white_balance' => 0.7, 'white_balance_max_shift' => 0.03]);

    [, $a, $b] = averageColour($careful);

    expect(inkShare($careful, Ink::Yellow))->toBeLessThan(inkShare($current, Ink::Yellow) - 0.04)
        ->and(inkShare($stronger, Ink::Yellow))->toBeLessThan(inkShare($careful, Ink::Yellow))
        ->and(hypot($a, $b))->toBeLessThan(hypot(...array_slice(averageColour($current), 1)));
});

it('leaves skin alone in the white balance, also without faces', function () {
    foreach ([[162, 124, 107], [227, 171, 155]] as $skin) {
        $plain = ditherPatch($skin, ['white_balance' => 0.0]);
        $stronger = ditherPatch($skin, ['white_balance' => 0.7, 'white_balance_max_shift' => 0.03]);

        [, $a, $b] = averageColour($stronger);
        [, $plainA, $plainB] = averageColour($plain);

        expect(inkShare($stronger, Ink::Green))->toBe(0.0)
            ->and(abs(inkShare($stronger, Ink::Red) - inkShare($plain, Ink::Red)))->toBeLessThan(0.03)
            ->and(abs(rad2deg(atan2($b, $a) - atan2($plainB, $plainA))))->toBeLessThan(2.0);
    }
});

it('leaves the faces out of the white balance', function () {
    $path = writeTestPhoto(120, 80, fn (int $x) => $x < 60 ? [200, 200, 200] : [214, 205, 180]);
    $face = new Face(0.5, 0.0, 0.5, 1.0, 0.9);

    config()->set('inks.dither.white_balance', 1.0);
    config()->set('inks.dither.white_balance_max_shift', 0.05);

    $action = app(DitherPhotoAction::class);
    $withoutFaces = $action->execute($path, 120, 80)->pixels;
    $withFace = $action->execute($path, 120, 80, faces: [$face])->pixels;

    expect($withFace)->not->toBe($withoutFaces);
});

it('fails on a file that is not an image', function () {
    app(DitherPhotoAction::class)->execute(__FILE__, 10, 10);
})->throws(RuntimeException::class);
