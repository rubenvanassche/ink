<?php

use App\Frame\Actions\ChooseBandAction;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetKind;

function candidate(WidgetKind $kind, int $score): WidgetCandidateData
{
    return new WidgetCandidateData($kind, $score, new WidgetData('moon', $kind->value, WidgetLayout::Text));
}

/**
 * @param  array<int, WidgetCandidateData>  $candidates
 * @param  array<int, WidgetKind>  $previous
 * @return array<int, WidgetKind>
 */
function band(array $candidates, array $previous = []): array
{
    return collect(ChooseBandAction::columns(app(ChooseBandAction::class)->execute($candidates, $previous)))
        ->map(fn (WidgetCandidateData $candidate) => $candidate->kind)
        ->all();
}

it('puts Weer first and fills the other columns with the highest scores', function () {
    expect(band([
        candidate(WidgetKind::Sun, 25),
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Moon, 10),
        candidate(WidgetKind::Wind, 56),
        candidate(WidgetKind::Daylight, 15),
        candidate(WidgetKind::Rain, 84),
    ]))->toBe([WidgetKind::Weather, WidgetKind::Rain, WidgetKind::Wind, WidgetKind::Sun]);
});

it('keeps Weer first whatever the other scores are', function () {
    expect(band([
        candidate(WidgetKind::Weather, 0),
        candidate(WidgetKind::Warning, 100),
        candidate(WidgetKind::Rain, 89),
        candidate(WidgetKind::Wind, 79),
        candidate(WidgetKind::UvIndex, 70),
    ]))->toBe([WidgetKind::Weather, WidgetKind::Warning, WidgetKind::Rain, WidgetKind::Wind]);
});

it('orders the columns by the fixed list, not by the score', function () {
    expect(band([
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Daylight, 35),
        candidate(WidgetKind::Pollen, 55),
        candidate(WidgetKind::Wind, 50),
    ]))->toBe([WidgetKind::Weather, WidgetKind::Wind, WidgetKind::Pollen, WidgetKind::Daylight]);
});

it('pins Batterij to the last column and leaves two columns to the scores', function () {
    expect(band([
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Battery, 0),
        candidate(WidgetKind::Warning, 95),
        candidate(WidgetKind::Rain, 89),
        candidate(WidgetKind::Wind, 79),
    ]))->toBe([WidgetKind::Weather, WidgetKind::Warning, WidgetKind::Rain, WidgetKind::Battery]);
});

it('shows fewer than four widgets when there are fewer candidates', function () {
    expect(band([candidate(WidgetKind::Weather, 100), candidate(WidgetKind::Sun, 25)]))
        ->toBe([WidgetKind::Weather, WidgetKind::Sun]);
});

it('gives the widgets of the previous frame 5 extra points, not the pinned ones', function () {
    $ranked = app(ChooseBandAction::class)->execute([
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Moon, 35),
        candidate(WidgetKind::Daylight, 33),
    ], [WidgetKind::Weather, WidgetKind::Daylight]);

    expect(collect($ranked)->map(fn (WidgetCandidateData $candidate) => [$candidate->kind, $candidate->bonus, $candidate->total()])->all())->toBe([
        [WidgetKind::Weather, 0, 100],
        [WidgetKind::Daylight, 5, 38],
        [WidgetKind::Moon, 0, 35],
    ]);
});

it('keeps a widget of the previous frame against a slightly higher score', function () {
    $candidates = [
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Wind, 56),
        candidate(WidgetKind::Pollen, 55),
        candidate(WidgetKind::Tomorrow, 60),
        candidate(WidgetKind::UvIndex, 60),
    ];

    expect(band($candidates))->toBe([WidgetKind::Weather, WidgetKind::Wind, WidgetKind::Tomorrow, WidgetKind::UvIndex])
        ->and(band($candidates, [WidgetKind::Weather, WidgetKind::Pollen, WidgetKind::Tomorrow, WidgetKind::UvIndex]))
        ->toBe([WidgetKind::Weather, WidgetKind::Tomorrow, WidgetKind::UvIndex, WidgetKind::Pollen]);
});

it('does not keep a widget of the previous frame when a clearly more important one appears', function () {
    expect(band([
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Sun, 25),
        candidate(WidgetKind::Moon, 35),
        candidate(WidgetKind::Daylight, 15),
        candidate(WidgetKind::Rain, 80),
    ], [WidgetKind::Weather, WidgetKind::Sun, WidgetKind::Moon, WidgetKind::Daylight]))
        ->toBe([WidgetKind::Weather, WidgetKind::Rain, WidgetKind::Sun, WidgetKind::Moon]);
});

it('ranks a warning above rain, also when the rain carries the bonus', function () {
    expect(band([
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Battery, 100),
        candidate(WidgetKind::Rain, 89),
        candidate(WidgetKind::Warning, 95),
        candidate(WidgetKind::Wind, 79),
    ], [WidgetKind::Rain, WidgetKind::Wind]))->toBe([WidgetKind::Weather, WidgetKind::Warning, WidgetKind::Rain, WidgetKind::Battery]);
});

it('breaks a tie with the widget that was shown, then the column order', function () {
    $tie = [
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Daylight, 30),
        candidate(WidgetKind::Moon, 30),
        candidate(WidgetKind::Sun, 30),
        candidate(WidgetKind::Pollen, 30),
    ];

    expect(band($tie))->toBe([WidgetKind::Weather, WidgetKind::Pollen, WidgetKind::Sun, WidgetKind::Moon])
        ->and(band([...$tie, candidate(WidgetKind::Wind, 25)], [WidgetKind::Wind]))
        ->toBe([WidgetKind::Weather, WidgetKind::Wind, WidgetKind::Pollen, WidgetKind::Sun])
        ->and(band([
            candidate(WidgetKind::Weather, 100),
            candidate(WidgetKind::Battery, 100),
            candidate(WidgetKind::Rain, 80),
            candidate(WidgetKind::Moon, 35),
            candidate(WidgetKind::Sun, 30),
        ], [WidgetKind::Sun]))
        ->toBe([WidgetKind::Weather, WidgetKind::Rain, WidgetKind::Sun, WidgetKind::Battery]);
});

it('marks the shown candidates and keeps the others with their scores', function () {
    $ranked = app(ChooseBandAction::class)->execute([
        candidate(WidgetKind::Weather, 100),
        candidate(WidgetKind::Sun, 25),
        candidate(WidgetKind::Moon, 10),
        candidate(WidgetKind::Daylight, 15),
        candidate(WidgetKind::Wind, 50),
    ]);

    expect(collect($ranked)->map(fn (WidgetCandidateData $candidate) => [$candidate->kind->value, $candidate->shown])->all())->toBe([
        ['weer', true],
        ['wind', true],
        ['zon', true],
        ['daglicht', true],
        ['maan', false],
    ]);
});
