<?php

use App\Frame\Actions\WriteInkPreviewAction;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;

it('paints each ink in its measured colour, adapted so the white ink is screen white', function () {
    config(['inks.palette' => [
        'white' => '#E8E8E8',
        'black' => '#191E21',
        'red' => '#B21318',
        'yellow' => '#EFDE44',
        'blue' => '#2157BA',
        'green' => '#125F20',
    ]]);

    $path = sys_get_temp_dir().'/'.uniqid('preview-test-').'.png';

    app(WriteInkPreviewAction::class)->execute(new InkMap(7, 1, "\x00\x01\x02\x03\x04\x05\xFF"), $path);

    $image = imagecreatefrompng($path);
    unlink($path);

    $colours = array_map(function (int $x) use ($image) {
        $colour = imagecolorsforindex($image, imagecolorat($image, $x, 0));

        return $colour['alpha'] === 127
            ? 'transparent'
            : sprintf('#%02X%02X%02X', $colour['red'], $colour['green'], $colour['blue']);
    }, range(0, 6));

    expect(imagesx($image))->toBe(7)
        ->and(imagesy($image))->toBe(1)
        ->and($colours)->toBe([
            ...array_map(fn (array $rgb) => sprintf('#%02X%02X%02X', ...$rgb), InkPalette::measured()->adaptedToWhite()->srgb),
            'transparent',
        ])
        ->and($colours[0])->toBe('#FFFFFF');
});
