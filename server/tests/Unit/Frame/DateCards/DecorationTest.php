<?php

use App\Frame\DateCards\CardText;
use App\Frame\DateCards\Decoration;
use App\Frame\Inks\Ink;

it('keeps the drawing away from the widest text of its days and months', function (Decoration $decoration) {
    $drawing = $decoration->drawing();

    if ($drawing->coversText()) {
        expect($decoration)->toBe(Decoration::NationalDay);

        return;
    }

    $canvas = $drawing->canvas();
    $margin = CardText::margin();

    foreach (CardText::boxes($drawing->days(), $drawing->months()) as [$left, $top, $right, $bottom]) {
        expect($canvas->paintedIn($left - $margin, $top - $margin, $right + $margin, $bottom + $margin))->toBeFalse();
    }
})->with(Decoration::cases());

it('keeps the drawing away from the card edges it does not run off on purpose', function (Decoration $decoration) {
    $drawing = $decoration->drawing();
    $canvas = $drawing->canvas();
    $margin = CardText::margin();

    expect($drawing->bleeds())->each->toBeIn(['top', 'right', 'bottom', 'left']);

    $bands = [
        'top' => [0, 0, 195, $margin - 1],
        'right' => [196 - $margin, 0, 195, 187],
        'bottom' => [0, 188 - $margin, 195, 187],
        'left' => [0, 0, $margin - 1, 187],
    ];

    foreach ($bands as $edge => [$left, $top, $right, $bottom]) {
        if (in_array($edge, $drawing->bleeds(), true)) {
            continue;
        }

        expect($canvas->paintedIn($left, $top, $right, $bottom))->toBeFalse("{$decoration->value} nearly touches the {$edge} edge");
    }
})->with(Decoration::cases());

it('keeps the lightsaber 10 pixels from every edge', function () {
    expect(Decoration::MayTheFourth->drawing()->canvas()->paintedIn(186, 0, 195, 195))->toBeFalse()
        ->and(Decoration::MayTheFourth->drawing()->canvas()->paintedIn(0, 178, 195, 195))->toBeFalse()
        ->and(Decoration::MayTheFourth->drawing()->canvas()->paintedIn(0, 0, 195, 9))->toBeFalse();
});

it('draws the same pixels every time, in the six inks only and without paint servers', function (Decoration $decoration) {
    $first = $decoration->drawing()->canvas();
    $second = $decoration->drawing()->canvas();

    expect($first->inkSvg())->toBe($second->inkSvg())
        ->and($first->screenSvg())->toBe($second->screenSvg())
        ->and($first->inkSvg())->not->toContain('url(');

    preg_match_all('/fill="([^"]+)"/', $first->inkSvg(), $fills);
    preg_match_all('/d="([^"]+)"/', $first->inkSvg(), $paths);

    expect($fills[1])->not->toBeEmpty()
        ->each->toBeIn(array_map(fn (Ink $ink) => $ink->canonicalColour(), Ink::cases()))
        ->and(implode('', $paths[1]))->toMatch('/^(M\d+ \d+h\d+v1h-\d+z)+$/');
})->with(Decoration::cases());

it('uses an ink as card colour and readable text on it', function (Decoration $decoration) {
    $drawing = $decoration->drawing();

    expect(Ink::fromConfigKey($drawing->background()))->toBeInstanceOf(Ink::class)
        ->and($drawing->textColours())->each->toBeIn(['white', 'black'])
        ->and($drawing->days())->each->toBeIn(array_keys(CardText::numbers()))
        ->and($drawing->months())->each->toBeIn(array_keys(CardText::months()));

    if (in_array($drawing->background(), ['white', 'yellow'], true)) {
        expect($drawing->textColours()['number'])->toBe('black');
    }
})->with(Decoration::cases());

it('shows the rain levels and the christmas steps as different drawings', function () {
    $svgs = collect([Decoration::LightRain, Decoration::Rain, Decoration::HeavyRain, Decoration::ChristmasStep1, Decoration::ChristmasStep2, Decoration::ChristmasStep3, Decoration::ChristmasStep4, Decoration::ChristmasStep5, Decoration::ChristmasStep6, Decoration::ChristmasStep7, Decoration::ChristmasEve])
        ->map(fn (Decoration $decoration) => $decoration->drawing()->canvas()->inkSvg());

    expect($svgs->unique())->toHaveCount(11);
});

it('keeps the alternatives out of the product', function () {
    expect(Decoration::products())->toHaveCount(38)
        ->and(Decoration::RainCloud->isAlternative())->toBeTrue()
        ->and(Decoration::Rain->isAlternative())->toBeFalse();
});
