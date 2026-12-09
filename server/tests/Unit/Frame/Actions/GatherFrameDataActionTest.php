<?php

use App\Frame\Actions\GatherFrameDataAction;
use App\Frame\Data\DateCardData;
use App\Frame\Data\Enums\CalendarColor;
use App\Frame\Data\FrameData;
use App\Frame\Data\LegendItemData;
use App\Frame\Icons\WeatherCondition;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Widgets\WidgetKind;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use App\Models\DateCard;
use App\Models\DeviceRequest;
use App\Models\PhotoShowing;
use App\Photos\Actions\ChooseFramePhotoAction;
use App\Weather\CurrentWeather;
use App\Weather\DayForecast;
use App\Weather\FakeWeatherSource;
use App\Weather\RainForecast;
use App\Weather\RainStep;
use App\Weather\WeatherReport;
use App\Weather\WeatherSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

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

it('takes the photo of the slot from the photo choice and stores it only for a device frame', function () {
    $moment = brussels('2026-12-08 15:00');

    expect(app(GatherFrameDataAction::class)->execute($moment)->photo)->toBe(app(ChooseFramePhotoAction::class)->execute($moment))
        ->and(PhotoShowing::query()->count())->toBe(0);

    $frame = app(GatherFrameDataAction::class)->execute($moment, forDevice: true);

    expect(PhotoShowing::query()->sole()->photo)->toBe($frame->photo)
        ->and(app(GatherFrameDataAction::class)->execute($moment)->photo)->toBe($frame->photo);
});

it('shows Weer with empty values and the widgets that need no weather on the time travel page', function () {
    app()->instance(WeatherSource::class, new FakeWeatherSource(situationReport('2027-03-14 15:00')));

    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 15:00'));

    expect(collect($frame->widgets)->pluck('title')->all())->toBe(['Weer', 'Zon', 'Maan', 'Daglicht'])
        ->and($frame->widgets[0]->value)->toBe('–')
        ->and($frame->weatherReport)->toBeNull()
        ->and(app(WeatherSource::class)->calls)->toBe(0);
});

it('builds the band of a device frame from the weather, and keeps it with the scores in the frame', function () {
    app()->instance(WeatherSource::class, new FakeWeatherSource(situationReport('2027-03-14 15:00', rain: [0, 2, 4, 1])));

    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 15:00'), forDevice: true);

    expect(collect($frame->widgets)->pluck('title')->all())->toBe(['Weer', 'Regen', 'Zon', 'Daglicht'])
        ->and($frame->widgets[0]->value)->toBe('9°')
        ->and($frame->weatherReport->current->temperature)->toBe(9.0)
        ->and(collect($frame->candidates)->map(fn ($candidate) => [$candidate->kind, $candidate->score, $candidate->shown])->all())->toBe([
            [WidgetKind::Weather, 100, true],
            [WidgetKind::Rain, 89, true],
            [WidgetKind::Sun, 25, true],
            [WidgetKind::Daylight, 15, true],
            [WidgetKind::Moon, 10, false],
        ]);
});

it('gives the date card of a device frame the forecast of its day', function () {
    app()->instance(WeatherSource::class, new FakeWeatherSource(situationReport('2027-03-16 15:00', dayRain: 12)));

    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-16 15:00'), forDevice: true);

    expect($frame->dateCard->decoration)->toBe('regendag')
        ->and(DateCard::forDay(brussels('2027-03-16'))->weather->precipitationMm)->toBe(12.0);
});

it('gives the widgets of the previous device frame the stability bonus', function () {
    app()->instance(WeatherSource::class, new FakeWeatherSource(situationReport('2027-03-14 15:00')));

    $previous = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 14:00'), forDevice: true);
    $previous->candidates = collect($previous->candidates)->each(fn ($candidate) => $candidate->shown = $candidate->kind !== WidgetKind::Moon)->all();
    RenderedFrame::forDeviceSlot(brussels('2027-03-14 14:00'))->writeSnapshot($previous);

    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 15:00'), forDevice: true);

    expect(collect($frame->candidates)->mapWithKeys(fn ($candidate) => [$candidate->kind->value => $candidate->bonus])->all())
        ->toBe(['weer' => 0, 'zon' => 5, 'daglicht' => 5, 'maan' => 0]);
});

it('shows the battery widget from the voltage the device reported last', function () {
    app()->instance(WeatherSource::class, new FakeWeatherSource(situationReport('2027-03-14 15:00')));

    DeviceRequest::factory()->create(['requested_at' => brussels('2027-03-14 13:00'), 'battery_mv' => 3410]);
    DeviceRequest::factory()->create(['requested_at' => brussels('2027-03-14 14:00'), 'battery_mv' => null]);

    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 15:00'), forDevice: true);

    expect(collect($frame->widgets)->pluck('title')->all())->toBe(['Weer', 'Zon', 'Daglicht', 'Batterij'])
        ->and(app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 15:00'))->widgets)->toHaveCount(4)
        ->and(collect(app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 15:00'))->widgets)->pluck('title'))->not->toContain('Batterij');
});

/** @param array<int, float> $rain */
function situationReport(string $moment, array $rain = [], float $dayRain = 0): WeatherReport
{
    $moment = brussels($moment);

    return new WeatherReport(
        fetchedAt: $moment->subMinutes(5),
        current: new CurrentWeather(9, WeatherCondition::Cloudy, 10),
        days: [new DayForecast($moment->format('Y-m-d'), WeatherCondition::Cloudy, 11, 4, $dayRain, windSpeed: 10)],
        rain: new RainForecast(10, collect(range(0, 14))->map(fn (int $step) => new RainStep($moment->addMinutes(10 * $step), $rain[$step] ?? 0))->all()),
        warnings: [],
    );
}

it('shows the date card the rules give, without storing it', function () {
    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-28 10:00'));

    expect($frame->dateCard)->toEqual(new DateCardData('Zondag', '28', 'maart', 'pasen'))
        ->and(DateCard::query()->count())->toBe(0);
});

it('keeps the date card of the day for device frames, and shows the kept card afterwards', function () {
    DateCard::query()->create(['date' => '2027-03-14', 'decoration' => 'regendag', 'rule' => 'regendag', 'priority' => 24]);

    $kept = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 15:00'), forDevice: true);
    $travel = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 18:00'));
    $tomorrow = app(GatherFrameDataAction::class)->execute(brussels('2027-03-15 07:00'), forDevice: true);

    expect($kept->dateCard->decoration)->toBe('regendag')
        ->and($travel->dateCard->decoration)->toBe('regendag')
        ->and($tomorrow->dateCard->decoration)->toBeNull()
        ->and(DateCard::query()->pluck('date')->all())->toBe(['2027-03-14', '2027-03-15']);
});

it('reads the shopping list and the garbage collections for a device frame, and keeps them in the frame', function () {
    Http::preventStrayRequests();

    config([
        'services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 5],
        'frame.groceries.entity' => 'todo.boodschappen',
        'frame.garbage.entity' => 'calendar.afval',
    ]);

    Http::fake(fn (Request $request) => str_contains($request->url(), '/api/services/todo/get_items')
        ? Http::response(['changed_states' => [], 'service_response' => ['todo.boodschappen' => ['items' => [['uid' => '1', 'summary' => 'Kokosmelk', 'status' => 'needs_action']]]]])
        : Http::response([['start' => ['date' => '2027-03-15'], 'end' => ['date' => '2027-03-16'], 'summary' => 'PMD', 'description' => '', 'location' => '', 'uid' => null, 'recurrence_id' => null, 'rrule' => null]]));

    app()->instance(WeatherSource::class, new FakeWeatherSource(situationReport('2027-03-14 19:00')));

    $this->travelTo(brussels('2027-03-14 18:55'));

    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 19:00'), forDevice: true);

    expect(collect($frame->widgets)->pluck('title')->all())->toBe(['Weer', 'Afval', 'Boodschappen', 'Zon'])
        ->and($frame->groceryList->items)->toBe(['Kokosmelk'])
        ->and($frame->garbageSchedule->collections[0]->type)->toBe('PMD')
        ->and(FrameData::from(json_decode($frame->toJson(), true))->garbageSchedule->collections[0]->date)->toBe('2027-03-15');
});

it('reads no shopping list and no garbage for the time travel page', function () {
    Http::preventStrayRequests();

    config(['frame.groceries.entity' => 'todo.boodschappen', 'frame.garbage.entity' => 'calendar.afval']);

    $frame = app(GatherFrameDataAction::class)->execute(brussels('2027-03-14 19:00'));

    expect($frame->groceryList)->toBeNull()
        ->and($frame->garbageSchedule)->toBeNull();

    Http::assertNothingSent();
});
