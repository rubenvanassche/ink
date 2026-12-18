<?php

use App\Frame\Widgets\SunArc;

/*
 * The distance of a point to the arc, measured along the normal: 0 on the arc. The arc is the
 * upper half of an ellipse with its centre at (85, 47) and radii 72 and 38.
 */
function distanceToArc(int $x, int $y): float
{
    $closest = INF;

    for ($step = 0; $step <= 4000; $step++) {
        $angle = M_PI * $step / 4000;

        $closest = min($closest, hypot($x - (85 - 72 * cos($angle)), $y - (47 - 38 * sin($angle))));
    }

    return $closest;
}

it('puts the centre of the sun on the arc at every time of day', function (float $progress) {
    [$x, $y] = (new SunArc)->sunCentre($progress);

    expect(distanceToArc($x, $y))->toBeLessThanOrEqual(M_SQRT1_2);
})->with([0.0, 0.1, 0.25, 0.4, 0.5, 0.6, 0.75, 0.9, 1.0]);

it('puts the sun on the ends of the arc at sunrise and sunset, on the horizon line', function () {
    $arc = new SunArc;

    expect($arc->sunCentre(0.0))->toBe([13, 47])
        ->and($arc->sunCentre(1.0))->toBe([157, 47])
        ->and($arc->dots()[0])->toBe([13, 47])
        ->and($arc->dots()[count($arc->dots()) - 1])->toBe([157, 47]);
});

it('spaces the dots of the arc evenly, each on the arc', function () {
    $dots = (new SunArc)->dots();

    foreach ($dots as $index => [$x, $y]) {
        expect(distanceToArc($x, $y))->toBeLessThanOrEqual(M_SQRT1_2);

        if ($index === 0) {
            continue;
        }

        [$previousX, $previousY] = $dots[$index - 1];

        expect(hypot($x - $previousX, $y - $previousY))->toBeGreaterThan(8.5)->toBeLessThan(11.5);
    }
});

it('keeps a clear ring around the sun', function (float $progress) {
    $arc = new SunArc;

    [$sunX, $sunY] = $arc->sunCentre($progress);

    $nearest = collect($arc->dots($progress))->map(fn (array $dot) => hypot($dot[0] - $sunX, $dot[1] - $sunY))->min();

    expect($nearest)->toBeGreaterThan(14)
        ->and(count($arc->dots($progress)))->toBeLessThan(count($arc->dots()));
})->with([0.0, 0.25, 0.5, 0.75, 1.0]);

it('draws whole pixels inside the drawing, and no sun while the sun is down', function () {
    $arc = new SunArc;

    $day = $arc->paths(0.5);
    $night = $arc->paths(null);

    preg_match_all('/M(-?\d+) (-?\d+)h(\d+)v1h-\d+z/', $day['line'].$day['ring'].$day['sun'], $rectangles, PREG_SET_ORDER);

    expect($rectangles)->not->toBeEmpty();

    foreach ($rectangles as [, $x, $y, $width]) {
        expect((int) $x)->toBeGreaterThanOrEqual(0)
            ->and((int) $x + (int) $width)->toBeLessThanOrEqual($arc->width)
            ->and((int) $y)->toBeGreaterThanOrEqual(0)
            ->and((int) $y)->toBeLessThan($arc->height);
    }

    expect($night['sun'])->toBeNull()
        ->and($night['ring'])->toBeNull()
        ->and($night['line'])->not->toBeEmpty();
});
