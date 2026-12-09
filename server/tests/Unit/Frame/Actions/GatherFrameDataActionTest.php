<?php

use App\Device\Actions\ChooseFakeFrameContentAction;
use App\Frame\Actions\GatherFrameDataAction;
use App\Frame\Data\DateCardData;
use App\Frame\Data\Enums\CalendarColor;
use App\Frame\Data\LegendItemData;
use App\Frame\Scenarios\ScenarioRepository;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use App\Models\DateCard;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('takes the calendar, the legend, the date card and the moment from real data', function () {
    config(['frame.calendars' => [['entity' => 'calendar.thuis', 'label' => 'Thuis', 'colour' => 'black']]]);

    CalendarEvent::query()->create([
        'calendar_id' => Calendar::query()->create(['entity_id' => 'calendar.thuis'])->id,
        'key' => 'kapper',
        'title' => 'Kapper',
        'all_day' => false,
        'starts_at' => brussels('2026-12-10 10:00')->utc(),
        'ends_at' => brussels('2026-12-10 11:00')->utc(),
    ]);

    $frame = app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 15:00')->utc());

    expect($frame->slug)->toBe('live-2026-12-08-1500')
        ->and($frame->updatedAt->toIso8601String())->toBe('2026-12-08T15:00:00+01:00')
        ->and($frame->updatedLabel())->toBe('Bijgewerkt di 8 dec · 15u')
        ->and($frame->dateCard)->toEqual(new DateCardData('Dinsdag', '8', 'december', 'kerst-stap-1'))
        ->and($frame->legend)->toEqual([new LegendItemData('Thuis', CalendarColor::Black)])
        ->and($frame->days)->toHaveCount(42)
        ->and($frame->days[0]->label)->toBe('7')
        ->and($frame->days[1]->today)->toBeTrue()
        ->and($frame->days[3]->events[0]->title)->toBe('Kapper');
});

it('takes the photo and the widgets from the fake content of that moment', function () {
    $moment = brussels('2026-12-08 15:00');

    $fake = app(ChooseFakeFrameContentAction::class)->execute($moment);
    $pressed = app(ChooseFakeFrameContentAction::class)->execute($moment, buttonPress: true);

    $frame = app(GatherFrameDataAction::class)->execute($moment);

    expect($frame->photo)->toBe($fake->photo)
        ->and($frame->widgets)->toEqual(app(ScenarioRepository::class)->find($fake->scenario)->widgets)
        ->and(app(GatherFrameDataAction::class)->execute($moment, buttonPress: true)->photo)->toBe($pressed->photo);
});

it('shows the date card the rules give, without storing it', function () {
    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-28 10:00'));

    expect($frame->dateCard)->toEqual(new DateCardData('Zondag', '28', 'maart', 'pasen'))
        ->and(DateCard::query()->count())->toBe(0);
});

it('keeps the date card of the day for device frames, and shows the kept card afterwards', function () {
    DateCard::query()->create(['date' => '2027-03-14', 'decoration' => 'regendag', 'rule' => 'regendag', 'priority' => 24]);

    $kept = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 15:00'), keepDateCard: true);
    $travel = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 18:00'));
    $tomorrow = app(GatherFrameDataAction::class)->execute(brussels('2027-03-15 07:00'), keepDateCard: true);

    expect($kept->dateCard->decoration)->toBe('regendag')
        ->and($travel->dateCard->decoration)->toBe('regendag')
        ->and($tomorrow->dateCard->decoration)->toBeNull()
        ->and(DateCard::query()->pluck('date')->all())->toBe(['2027-03-14', '2027-03-15']);
});
