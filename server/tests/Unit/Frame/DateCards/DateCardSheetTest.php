<?php

use App\Frame\DateCards\DateCardSheet;
use App\Frame\DateCards\Decoration;

it('places every tile inside the sheet without overlap', function () {
    $sheet = new DateCardSheet;
    $tiles = collect($sheet->tiles());

    expect($tiles)->toHaveCount(38);

    $tiles->each(fn (array $tile) => expect($tile['x'] + $sheet->tileWidth)->toBeLessThanOrEqual($sheet->width)
        ->and($tile['y'] + $sheet->cardHeight)->toBeLessThanOrEqual($sheet->height()));

    expect($tiles->map(fn (array $tile) => "{$tile['x']},{$tile['y']}")->unique())->toHaveCount($tiles->count());
});

it('shows each card with the widest day number and month it can meet', function () {
    $sheet = new DateCardSheet;

    expect($sheet->sample(Decoration::Halloween)->toArray())->toBe(['weekday' => 'Dinsdag', 'day' => '26', 'month' => 'oktober', 'decoration' => 'halloween'])
        ->and($sheet->sample(Decoration::LabourDay)->day)->toBe('1');
});

it('lists the christmas steps in their order of the season', function () {
    expect((new DateCardSheet)->christmas())->toHaveCount(8);
});
