<?php

use App\Frame\Actions\SnapInterfaceToInksAction;
use App\Frame\Inks\Ink;

/** @param array<int, array{0: int, 1: int, 2: int, 3: int}> $pixels red, green, blue, GD alpha (0 opaque, 127 transparent) */
function snapPixels(array $pixels): string
{
    $image = imagecreatetruecolor(count($pixels), 1);
    imagealphablending($image, false);
    imagesavealpha($image, true);

    foreach ($pixels as $x => [$r, $g, $b, $alpha]) {
        imagesetpixel($image, $x, 0, imagecolorallocatealpha($image, $r, $g, $b, $alpha));
    }

    $path = sys_get_temp_dir().'/'.uniqid('snap-test-').'.png';
    imagepng($image, $path);

    try {
        return app(SnapInterfaceToInksAction::class)->execute($path)->pixels;
    } finally {
        unlink($path);
    }
}

/**
 * Snaps a 15 by 7 image and returns the inks of the middle row.
 *
 * @param  callable(int): array{0: int, 1: int, 2: int}  $colourOfColumn
 */
function snapColumns(callable $colourOfColumn): string
{
    $image = imagecreatetruecolor(15, 7);

    for ($x = 0; $x < 15; $x++) {
        [$r, $g, $b] = $colourOfColumn($x);

        imagefilledrectangle($image, $x, 0, $x, 6, imagecolorallocate($image, $r, $g, $b));
    }

    $path = sys_get_temp_dir().'/'.uniqid('snap-test-').'.png';
    imagepng($image, $path);

    try {
        return bin2hex(substr(app(SnapInterfaceToInksAction::class)->execute($path)->pixels, 3 * 15, 15));
    } finally {
        unlink($path);
    }
}

it('reads the size of the PNG', function () {
    $path = sys_get_temp_dir().'/'.uniqid('snap-test-').'.png';
    imagepng(imagecreatetruecolor(6, 4), $path);

    $map = app(SnapInterfaceToInksAction::class)->execute($path);
    unlink($path);

    expect($map->width)->toBe(6)
        ->and($map->height)->toBe(4)
        ->and(strlen($map->pixels))->toBe(24);
});

it('makes pixels below half opacity transparent', function () {
    $pixels = snapPixels([
        [0, 0, 0, 127],
        [0, 0, 0, 64],
        [0, 0, 0, 63],
        [0, 0, 0, 0],
    ]);

    expect(bin2hex($pixels))->toBe('ffff0101');
});

it('snaps every canonical colour to its own ink', function (Ink $ink) {
    [$r, $g, $b] = sscanf($ink->canonicalColour(), '#%02x%02x%02x');

    expect(ord(snapPixels([[$r, $g, $b, 0]])))->toBe($ink->index());
})->with(Ink::cases());

it('snaps the design paper to white and the design ink to black', function () {
    expect(bin2hex(snapPixels([[0xF4, 0xF2, 0xED, 0], [0x1F, 0x1D, 0x1A, 0]])))->toBe('0001');
});

it('snaps anti aliased grey text edges to black or white only', function () {
    $edges = [];

    for ($step = 0; $step <= 10; $step++) {
        $edges[] = [(int) round(31 + 21.3 * $step), (int) round(29 + 21.3 * $step), (int) round(26 + 21.1 * $step), 0];
    }

    expect(count_chars(snapPixels($edges), 3))->toBe("\x00\x01");
});

it('snaps the anti aliased edge between two inks to one of those two inks', function (Ink $from, Ink $to) {
    [$fromR, $fromG, $fromB] = sscanf($from->canonicalColour(), '#%02x%02x%02x');
    [$toR, $toG, $toB] = sscanf($to->canonicalColour(), '#%02x%02x%02x');

    $edges = [];

    for ($step = 0; $step <= 16; $step++) {
        $share = $step / 16;

        $edges[] = [
            (int) round($fromR + ($toR - $fromR) * $share),
            (int) round($fromG + ($toG - $fromG) * $share),
            (int) round($fromB + ($toB - $fromB) * $share),
            0,
        ];
    }

    $inks = array_map(ord(...), str_split(count_chars(snapPixels($edges), 3)));

    expect($inks)->toEqualCanonicalizing([$from->index(), $to->index()]);
})->with([
    'green and white' => [Ink::Green, Ink::White],
    'red and white' => [Ink::Red, Ink::White],
    'blue and white' => [Ink::Blue, Ink::White],
    'yellow and black' => [Ink::Yellow, Ink::Black],
    'white and black' => [Ink::White, Ink::Black],
    'green and black' => [Ink::Green, Ink::Black],
]);

it('gives a thin dark stroke on paper the edge pixels it covers for 40 percent', function () {
    config(['inks.snap.stroke_share' => 0.35]);

    $columns = snapColumns(fn (int $x) => match ($x) {
        6 => [153, 153, 153],
        7 => [0, 0, 0],
        default => [255, 255, 255],
    });

    expect($columns)->toBe('000000000000010100000000000000');
});

it('gives a thin light stroke on a dark bar the edge pixels it covers for 40 percent', function () {
    config(['inks.snap.stroke_share' => 0.35]);

    $columns = snapColumns(fn (int $x) => match ($x) {
        6 => [102, 255, 102],
        7 => [255, 255, 255],
        default => [0, 255, 0],
    });

    expect($columns)->toBe('050505050505000005050505050505');
});

it('does not give a stroke the edge pixels it covers for less than the stroke share', function () {
    config(['inks.snap.stroke_share' => 0.35]);

    $columns = snapColumns(fn (int $x) => match ($x) {
        6 => [179, 179, 179],
        7 => [0, 0, 0],
        default => [255, 255, 255],
    });

    expect($columns)->toBe('000000000000000100000000000000');
});

it('snaps to the nearest ink when neither ink is clearly the stroke', function () {
    config(['inks.snap.stroke_share' => 0.35]);

    $columns = snapColumns(fn (int $x) => match (true) {
        $x < 7 => [0, 0, 0],
        $x === 7 => [153, 153, 153],
        default => [255, 255, 255],
    });

    expect($columns)->toBe('010101010101010000000000000000');
});

it('snaps edge pixels to the nearest ink with a stroke share of one half', function () {
    config(['inks.snap.stroke_share' => 0.5]);

    $columns = snapColumns(fn (int $x) => match ($x) {
        6 => [153, 153, 153],
        7 => [0, 0, 0],
        default => [255, 255, 255],
    });

    expect($columns)->toBe('000000000000000100000000000000');
});

it('fails on a file that is not a PNG', function () {
    app(SnapInterfaceToInksAction::class)->execute(__FILE__);
})->throws(RuntimeException::class);
