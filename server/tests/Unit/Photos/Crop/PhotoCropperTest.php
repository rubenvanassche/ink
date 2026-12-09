<?php

use App\Photos\Crop\PhotoCrop;
use App\Photos\Crop\PhotoCropper;
use App\Photos\Crop\SkipReason;
use App\Photos\Faces\Face;

/*
 * Invented photo sizes and face boxes. The target is the photo area of the frame: 1200 by
 * 690 pixels, the band over its bottom 106 pixels. A portrait photo of 1536 by 2048 gets a
 * window of 1536 by 883, of which the top 747 pixels are above the band.
 */
function cropOf(int $width, int $height, ?array $faces): PhotoCrop
{
    return (new PhotoCropper)->crop($width, $height, $faces, 1200, 690, 106);
}

/** A face box in pixels of a photo of this size. */
function faceAt(int $width, int $height, float $left, float $top, float $size, float $score = 0.9): Face
{
    return new Face($left / $width, $top / $height, $size / $width, $size * 0.75 / $height, $score);
}

/** @return array{0: float, 1: float} the top and bottom of a face box in pixels */
function faceRows(Face $face, int $height): array
{
    return [$face->y * $height, ($face->y + $face->height) * $height];
}

it('takes the largest window of the photo area shape and never zooms in', function (int $width, int $height, array $window) {
    $crop = cropOf($width, $height, []);

    expect([$crop->width, $crop->height])->toBe($window);
})->with([
    'portrait' => [1536, 2048, [1536, 883]],
    'landscape' => [2048, 1536, [2048, 1178]],
    'wide' => [3000, 1000, [1739, 1000]],
    'camera' => [6000, 4000, [6000, 3450]],
]);

it('centres a photo without faces and moves the window a little above the middle', function () {
    $crop = cropOf(1536, 2048, []);

    expect($crop->x)->toBe(0)
        ->and($crop->y)->toBe((int) round((2048 - 883) * 0.35))
        ->and($crop->skipped())->toBeFalse()
        ->and($crop->withFaces)->toBeFalse();
});

it('crops a photo whose faces were not searched yet like one without faces', function () {
    expect(cropOf(1536, 2048, null))->toEqual(cropOf(1536, 2048, []));
});

it('keeps a face with headroom in the upper part of the window, above the band', function () {
    $face = faceAt(1536, 2048, 600, 1400, 200);

    $crop = cropOf(1536, 2048, [$face]);

    [$top, $bottom] = faceRows($face, 2048);

    $safeBottom = $crop->y + 883 * (690 - 106) / 690;

    expect($crop->skipped())->toBeFalse()
        ->and($crop->kept)->toBe([0])
        ->and($top - 0.6 * ($bottom - $top))->toBeGreaterThanOrEqual((float) $crop->y)
        ->and($bottom)->toBeLessThan($safeBottom)
        ->and(($top + $bottom) / 2 - $crop->y)->toBeLessThan($crop->height / 2);
});

it('moves the window sideways to a face off centre in a wide photo', function () {
    $face = faceAt(4000, 1500, 3400, 500, 200);

    $crop = cropOf(4000, 1500, [$face]);

    expect($crop->x)->toBeGreaterThan(4000 - $crop->width - 1)
        ->and($crop->kept)->toBe([0]);
});

it('keeps two faces of a group in one window', function () {
    $faces = [faceAt(1536, 2048, 300, 700, 180), faceAt(1536, 2048, 900, 900, 160)];

    $crop = cropOf(1536, 2048, $faces);

    expect($crop->skipped())->toBeFalse()
        ->and($crop->kept)->toEqualCanonicalizing([0, 1])
        ->and($crop->y)->toBeLessThanOrEqual(700 - 0.6 * 135)
        ->and(900 + 120)->toBeLessThan($crop->y + 883 * 584 / 690);
});

it('skips a portrait photo whose two main faces are too far apart for the wide window', function () {
    $faces = [faceAt(1536, 2048, 1000, 500, 160), faceAt(1536, 2048, 400, 1500, 140)];

    $crop = cropOf(1536, 2048, $faces);

    expect($crop->skipReason)->toBe(SkipReason::FacesTooFarApart)
        ->and($crop->kept)->toBe([0])
        ->and($crop->dropped)->toBe([1]);
});

it('gives up the headroom before it skips faces that fit only without it', function () {
    $faces = [faceAt(1536, 2048, 300, 600, 200), faceAt(1536, 2048, 900, 1110, 200)];

    $crop = cropOf(1536, 2048, $faces);

    expect($crop->skipped())->toBeFalse()
        ->and($crop->kept)->toEqualCanonicalizing([0, 1])
        ->and($crop->y)->toBeLessThanOrEqual(600)
        ->and(1110 + 150)->toBeLessThanOrEqual((int) ceil($crop->y + 883 * 584 / 690));
});

it('skips a close up whose face is taller than the part above the band', function () {
    $crop = cropOf(1600, 2400, [new Face(0.2, 0.3, 0.6, 0.4, 0.8)]);

    expect($crop->skipReason)->toBe(SkipReason::FaceTooLarge)
        ->and($crop->kept)->toBe([0]);
});

it('leaves out a small face in the background that does not fit, and keeps the main face', function () {
    $faces = [faceAt(1536, 2048, 600, 600, 220), faceAt(1536, 2048, 100, 1800, 80)];

    $crop = cropOf(1536, 2048, $faces);

    expect($crop->skipped())->toBeFalse()
        ->and($crop->kept)->toBe([0])
        ->and($crop->dropped)->toBe([1]);
});

it('takes a small face along when it fits next to the main face', function () {
    $faces = [faceAt(1536, 2048, 600, 600, 220), faceAt(1536, 2048, 1200, 750, 80)];

    expect(cropOf(1536, 2048, $faces)->kept)->toBe([0, 1]);
});

it('ignores faces smaller than 3% of the short side, such as false hits in the background', function () {
    $faces = [faceAt(1536, 2048, 100, 100, 30), faceAt(1536, 2048, 1400, 1900, 40)];

    $crop = cropOf(1536, 2048, $faces);

    expect($crop->ignored)->toBe([0, 1])
        ->and($crop->kept)->toBe([])
        ->and($crop)->toEqual(new PhotoCrop(0, (int) round((2048 - 883) * 0.35), 1536, 883, ignored: [0, 1]));
});

it('skips a face so low in the photo that the band would cover it', function () {
    $crop = cropOf(2048, 1536, [faceAt(2048, 1536, 900, 1400, 120)]);

    expect($crop->skipReason)->toBe(SkipReason::FaceTooLarge);
});

it('skips a photo that would be enlarged more than 1.25 times', function (int $width, int $height, bool $skipped) {
    expect(cropOf($width, $height, [])->skipReason)->toBe($skipped ? SkipReason::TooSmall : null);
})->with([
    'wide enough' => [960, 1280, false],
    'too narrow' => [900, 1200, true],
    'too low for its width' => [1600, 500, true],
]);
