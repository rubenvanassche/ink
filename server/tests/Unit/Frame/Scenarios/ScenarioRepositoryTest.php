<?php

use App\Frame\Data\DateCardData;
use App\Frame\Data\DayData;
use App\Frame\Data\FrameData;
use App\Frame\Data\WidgetData;
use App\Frame\DateCards\Decoration;
use App\Frame\Scenarios\ScenarioRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

dataset('scenarios', [
    '2026-12-24_1600_kerstavond',
    '2027-01-14_0700_sneeuw',
    '2027-02-07_1000_gewone-dag',
    '2027-05-01_0900_1-mei',
    '2027-07-21_1800_nationale-feestdag',
    '2027-10-25_1700_halloween-afval',
]);

it('lists the six design scenarios', function () {
    expect(app(ScenarioRepository::class)->slugs())->toHaveCount(6);
});

it('loads every scenario into frame data', function (string $slug) {
    $frame = app(ScenarioRepository::class)->find($slug);

    expect($frame)->toBeInstanceOf(FrameData::class)
        ->and($frame->slug)->toBe($slug)
        ->and($frame->days)->toHaveCount(42)->each->toBeInstanceOf(DayData::class)
        ->and($frame->widgets)->toHaveCount(4)->each->toBeInstanceOf(WidgetData::class)
        ->and(collect($frame->days)->where('today', true))->toHaveCount(1)
        ->and($frame->photoPath())->toBeFile();
})->with('scenarios');

it('gives every date card a drawing that fits its day and month', function () {
    $repository = app(ScenarioRepository::class);

    $cards = collect($repository->slugs())
        ->map(fn (string $slug) => $repository->find($slug)->dateCard)
        ->filter(fn (DateCardData $card) => $card->decoration !== null);

    expect($cards)->not->toBeEmpty();

    $cards->each(function (DateCardData $card) {
        $drawing = Decoration::from($card->decoration)->drawing();

        expect((int) $card->day)->toBeIn($drawing->days())
            ->and($card->month)->toBeIn($drawing->months());
    });
});

it('shows no Aandoen widget and keeps four widgets in the snow band', function () {
    $repository = app(ScenarioRepository::class);

    $titles = collect($repository->slugs())
        ->flatMap(fn (string $slug) => $repository->find($slug)->widgets)
        ->map->title;

    expect($titles)->not->toContain('Aandoen')
        ->and(collect($repository->find('2027-01-14_0700_sneeuw')->widgets)->map->title->all())->toBe(['Weer', 'Wind', 'Zon', 'Daglicht']);
});

it('throws a not found exception for an unknown scenario', function () {
    app(ScenarioRepository::class)->find('does-not-exist');
})->throws(NotFoundHttpException::class);

it('reads the forecast a scenario stands for', function () {
    $repository = app(ScenarioRepository::class);

    expect($repository->weather('2027-01-14_0700_sneeuw')->snowfallCm)->toBeGreaterThan(0)
        ->and($repository->weather('2027-02-07_1000_gewone-dag'))->toBeNull();
});
