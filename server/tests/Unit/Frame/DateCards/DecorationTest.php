<?php

use App\Frame\DateCards\Decoration;
use App\Frame\Inks\Ink;

/*
 * The rightmost pixel of the text of a card in the corner layout (weekday 17 px, number 112 px,
 * month 24 px), measured from the snapped render. A drawing keeps 6 pixels away from the
 * widest text of the days and months it is made for.
 */
function cardTextBoxes(array $days, array $months): array
{
    $weekday = 164;
    $numbers = [
        1 => 46, 2 => 66, 3 => 63, 4 => 66, 5 => 62, 6 => 67, 7 => 61, 8 => 64, 9 => 67, 10 => 113,
        11 => 88, 12 => 108, 13 => 105, 14 => 108, 15 => 104, 16 => 109, 17 => 103, 18 => 106, 19 => 109, 20 => 133,
        21 => 108, 22 => 128, 23 => 125, 24 => 128, 25 => 124, 26 => 129, 27 => 123, 28 => 126, 29 => 129, 30 => 129,
        31 => 104,
    ];
    $monthWidths = [
        'januari' => 93, 'februari' => 104, 'maart' => 84, 'april' => 63, 'mei' => 54, 'juni' => 53,
        'juli' => 45, 'augustus' => 120, 'september' => 142, 'oktober' => 105, 'november' => 134, 'december' => 133,
    ];

    return [
        [0, 16, $weekday, 30],
        [0, 37, max(array_map(fn (int $day) => $numbers[$day], $days)), 118],
        [0, 131, max(array_map(fn (string $month) => $monthWidths[$month], $months)), 153],
    ];
}

it('draws every card in the six inks for the panel and in flat colours for the screen', function (Decoration $decoration) {
    $art = $decoration->art();

    preg_match_all('/fill="([^"]+)"/', $art->inkSvg, $fills);

    expect($fills[1])->not->toBeEmpty()
        ->each->toBeIn(array_map(fn (Ink $ink) => $ink->canonicalColour(), Ink::cases()))
        ->and($art->screenSvg)->not->toBe('')
        ->and(Ink::fromConfigKey($art->background))->toBeInstanceOf(Ink::class);
})->with(Decoration::cases());

it('keeps the drawing away from the widest text of its days and months', function (Decoration $decoration) {
    $drawing = $decoration->drawing();

    if ($drawing->inverseClip() !== null) {
        expect($decoration)->toBe(Decoration::NationalDay);

        return;
    }

    $canvas = $drawing->canvas();

    foreach (cardTextBoxes($drawing->days(), $drawing->months()) as [$left, $top, $right, $bottom]) {
        expect($canvas->paintedIn($left - 6, $top - 6, $right + 6, $bottom + 6))->toBeFalse();
    }
})->with(Decoration::cases());
