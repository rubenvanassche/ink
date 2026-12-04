<?php

use App\Device\Actions\ChooseFakeFrameContentAction;
use App\Frame\Rendering\SamplePhotos;
use App\Frame\Scenarios\ScenarioRepository;

it('moves one scenario and one photo further every hour', function () {
    $action = app(ChooseFakeFrameContentAction::class);

    $contents = collect(range(7, 12))->map(fn (int $hour) => $action->execute(brussels(sprintf('2026-12-04 %02d:00', $hour))));

    expect($contents->pluck('scenario')->sort()->values()->all())->toBe(app(ScenarioRepository::class)->slugs())
        ->and($contents->pluck('photo')->unique())->toHaveCount(6)
        ->and(app(SamplePhotos::class)->all())->toContain(...$contents->pluck('photo'));
});

it('chooses the same content for the same slot', function () {
    $action = app(ChooseFakeFrameContentAction::class);

    expect($action->execute(brussels('2026-12-04 15:00')))->toEqual($action->execute(brussels('2026-12-04 15:00')));
});

it('keeps the scenario of the hour on a button press and shows another photo', function (string $moment) {
    $action = app(ChooseFakeFrameContentAction::class);

    $slot = $action->execute(brussels('2026-12-04 15:00'));
    $press = $action->execute(brussels($moment), buttonPress: true);

    expect($press->scenario)->toBe($slot->scenario)
        ->and($press->photo)->not->toBe($slot->photo);
})->with(['2026-12-04 15:00', '2026-12-04 15:01', '2026-12-04 15:17:30', '2026-12-04 15:59:59']);
