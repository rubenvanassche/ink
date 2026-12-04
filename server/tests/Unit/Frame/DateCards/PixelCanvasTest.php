<?php

use App\Frame\DateCards\PixelCanvas;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMix;

it('keeps a pixel when its centre lies inside the shape', function () {
    $canvas = (new PixelCanvas(10, 10))->circle(5, 5, 2, 'red');

    expect($canvas->inkAt(4, 4))->toBe(Ink::Red)
        ->and($canvas->inkAt(5, 5))->toBe(Ink::Red)
        ->and($canvas->inkAt(3, 3))->toBeNull()
        ->and($canvas->inkAt(2, 5))->toBeNull();
});

it('draws lines of the full width, also on the diagonal', function () {
    $canvas = (new PixelCanvas(20, 20))->line(2, 2, 17, 17, 'white', 2);

    for ($i = 3; $i < 17; $i++) {
        expect($canvas->inkAt($i, $i))->toBe(Ink::White)
            ->and($canvas->inkAt($i + 1, $i))->toBe(Ink::White);
    }
});

it('resolves a mix to the inks of its tile for the panel', function () {
    $canvas = (new PixelCanvas(8, 8))->rect(0, 0, 8, 8, 'light_orange');

    $mix = InkMix::fromConfig(config('inks.mixes.light_orange'));

    for ($y = 0; $y < 8; $y++) {
        for ($x = 0; $x < 8; $x++) {
            expect($canvas->paintAt($x, $y))->toBe('light_orange')
                ->and($canvas->inkAt($x, $y))->toBe($mix->inkAt($x, $y));
        }
    }
});

it('rejects a paint that is neither an ink nor a mix', function () {
    (new PixelCanvas(4, 4))->rect(0, 0, 2, 2, 'mauve');
})->throws(InvalidArgumentException::class);

it('erases with a null paint', function () {
    $canvas = (new PixelCanvas(6, 6))->rect(0, 0, 6, 6, 'blue')->rect(2, 2, 2, 2, null);

    expect($canvas->inkAt(2, 2))->toBeNull()
        ->and($canvas->inkAt(1, 1))->toBe(Ink::Blue);
});

it('places hand drawn pixels from a legend', function () {
    $canvas = (new PixelCanvas(4, 2))->pixels(1, 0, ['X.', '.Y'], ['X' => 'black', 'Y' => 'yellow']);

    expect($canvas->inkAt(1, 0))->toBe(Ink::Black)
        ->and($canvas->inkAt(2, 0))->toBeNull()
        ->and($canvas->inkAt(2, 1))->toBe(Ink::Yellow);
});

it('draws an outline around the given paints on empty pixels only', function () {
    $canvas = (new PixelCanvas(10, 10))
        ->rect(4, 4, 2, 2, 'red')
        ->rect(0, 0, 1, 1, 'blue')
        ->outline('black', ['red'], 2);

    expect($canvas->inkAt(2, 4))->toBe(Ink::Black)
        ->and($canvas->inkAt(1, 4))->toBeNull()
        ->and($canvas->inkAt(4, 4))->toBe(Ink::Red)
        ->and($canvas->inkAt(0, 0))->toBe(Ink::Blue);
});

it('keeps paint inside the base shape and leaves erased pixels alone', function () {
    $canvas = (new PixelCanvas(10, 10))
        ->rect(0, 0, 10, 10, 'white')
        ->clipped(
            fn (PixelCanvas $layer) => $layer->rect(0, 0, 5, 10, 'yellow'),
            fn (PixelCanvas $layer) => $layer->rect(0, 4, 10, 2, 'red')->rect(0, 0, 1, 1, null),
        );

    expect($canvas->inkAt(2, 4))->toBe(Ink::Red)
        ->and($canvas->inkAt(2, 0))->toBe(Ink::Yellow)
        ->and($canvas->inkAt(7, 4))->toBe(Ink::White)
        ->and($canvas->inkAt(0, 0))->toBe(Ink::White);
});

it('writes the ink theme in canonical colours and the screen theme in flat colours', function () {
    $canvas = (new PixelCanvas(10, 2))->rect(2, 0, 3, 1, 'red')->rect(0, 1, 2, 1, 'pink');

    expect($canvas->inkSvg())->toContain('<path fill="#FF0000" d="M2 0h3v1h-3z')
        ->and($canvas->inkSvg())->not->toContain(config('inks.mixes.pink.target'))
        ->and($canvas->screenSvg())->toBe('<path fill="'.PixelCanvas::screenColour('red').'" d="M2 0h3v1h-3z"></path><path fill="'.config('inks.mixes.pink.target').'" d="M0 1h2v1h-2z"></path>');
});

it('finds painted pixels in a rectangle', function () {
    $canvas = (new PixelCanvas(10, 10))->rect(6, 6, 1, 1, 'green');

    expect($canvas->paintedIn(0, 0, 5, 9))->toBeFalse()
        ->and($canvas->paintedIn(6, 6, 6, 6))->toBeTrue();
});
