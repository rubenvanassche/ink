<?php

use App\Frame\Actions\WriteReducedInkPreviewAction;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;

it('averages each block in linear light', function () {
    $path = sys_get_temp_dir().'/'.uniqid('reduced-test-').'.png';

    // Left block: a black and white checker. Right block: all white.
    $pixels = "\x00\x01\x00\x00".
              "\x01\x00\x00\x00";

    app(WriteReducedInkPreviewAction::class)->execute(new InkMap(4, 2, $pixels), $path, 2, InkPalette::canonical());

    $image = imagecreatefrompng($path);
    unlink($path);

    expect(imagesx($image))->toBe(2)
        ->and(imagesy($image))->toBe(1)
        ->and(imagecolorsforindex($image, imagecolorat($image, 0, 0)))->toMatchArray(['red' => 188, 'green' => 188, 'blue' => 188])
        ->and(imagecolorsforindex($image, imagecolorat($image, 1, 0)))->toMatchArray(['red' => 255, 'green' => 255, 'blue' => 255]);
});
