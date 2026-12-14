<?php

use App\Frame\Actions\ChooseBandAction;
use App\Frame\Actions\GatherFrameDataAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\FrameData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use App\Models\DateCard;
use App\Weather\CurrentWeather;
use App\Weather\WeatherReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->renders = [];

    $this->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(function (FrameData $frame, RenderedFrame $into) {
            $this->renders[] = ['into' => $into, 'snapshot' => $frame];

            return $into;
        });

    writeConfigFile(<<<'YAML'
calendars:
  - entity: calendar.thuis
    label: Thuis
    colour: black
birthdays:
  - name: Oma
    date: 1950-01-20
YAML);

    $this->travelTo(brussels('2026-12-08 15:20'));
});

function storeRefreshedCalendar(string $from = '2026-11-30', string $until = '2027-06-07'): Calendar
{
    return Calendar::query()->create([
        'entity_id' => 'calendar.thuis',
        'refreshed_at' => now(),
        'refreshed_from' => brussels($from)->utc(),
        'refreshed_until' => brussels($until)->utc(),
    ]);
}

function timeTravelCandidate(WidgetKind $kind, int $score): WidgetCandidateData
{
    return new WidgetCandidateData($kind, $score, new WidgetData(icon: 'moon', title: ucfirst($kind->value), layout: WidgetLayout::Text, value: 'iets'));
}

/**
 * A device frame whose snapshot holds these candidates, ranked by the band.
 *
 * @param  array<int, WidgetCandidateData>  $candidates
 * @param  array<int, WidgetKind>  $previous
 */
function storeTimeTravelDeviceFrame(RenderedFrame $folder, CarbonImmutable $moment, array $candidates = [], array $previous = [], ?WeatherReport $weather = null, string $photo = 'foto.jpg'): void
{
    $frame = app(GatherFrameDataAction::class)->execute($moment);

    if ($candidates !== []) {
        $frame->candidates = app(ChooseBandAction::class)->execute($candidates, $previous);
        $frame->widgets = collect(ChooseBandAction::columns($frame->candidates))->map(fn (WidgetCandidateData $candidate) => $candidate->widget)->all();
    }

    $frame->weatherReport = $weather;
    $frame->photo = $photo;

    $folder->writeSnapshot($frame);
}

/**
 * The widgets of the sheet in their order, with the outcome and the reason the page shows.
 *
 * @return array<string, array{outcome: WidgetOutcome, reason: string}>
 */
function sheetVerdicts(string $sheet): array
{
    preg_match_all('/data-widget="(?!datum)([a-z]+)".*?data-outcome="([a-z-]+)".*?<p>(.*?)<\/p>/s', $sheet, $matches, PREG_SET_ORDER);

    return collect($matches)->mapWithKeys(fn (array $match) => [$match[1] => [
        'outcome' => WidgetOutcome::from($match[2]),
        'reason' => html_entity_decode($match[3], ENT_QUOTES),
    ]])->all();
}

it('shows the chosen date and hour and renders its frame from the stored events', function () {
    $calendar = storeRefreshedCalendar();

    CalendarEvent::query()->create([
        'calendar_id' => $calendar->id,
        'key' => 'kapper',
        'title' => 'Kapper',
        'all_day' => false,
        'starts_at' => brussels('2027-01-15 10:00')->utc(),
        'ends_at' => brussels('2027-01-15 11:00')->utc(),
    ]);

    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '07:00']))
        ->assertOk()
        ->assertSee('Thursday 14 January 2027, 07:00')
        ->assertSee(route('preview.timeTravelFrames.show', ['date' => '2027-01-14', 'time' => '07:00']))
        ->assertSee('value="2027-01-14"', false)
        ->assertSee('value="07:00"', false)
        ->assertSee(route('preview.timeTravel.show', ['date' => '2027-01-21', 'time' => '07:00']));

    expect($this->renders)->toBe([]);

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2027-01-14', 'time' => '07:00']))
        ->assertRedirectContains('/preview/files/time-travel/2027-01-14/0700/ink-adapted.png');

    /** @var FrameData $snapshot */
    $snapshot = $this->renders[0]['snapshot'];

    expect($this->renders[0]['into'])->toEqual(new RenderedFrame('time-travel/2027-01-14/0700'))
        ->and($snapshot->updatedAt->toIso8601String())->toBe('2027-01-14T07:00:00+01:00')
        ->and($snapshot->dateCard->weekday)->toBe('Donderdag')
        ->and($snapshot->days[0]->label)->toBe('11')
        ->and($snapshot->days[3]->today)->toBeTrue()
        ->and($snapshot->days[4]->events[0]->title)->toBe('Kapper')
        ->and($snapshot->days[9]->birthday)->toBe('Oma')
        ->and($snapshot->legend[0]->name)->toBe('Thuis');
});

it('links the picture directly once it is rendered for the same data', function () {
    $this->get(route('preview.timeTravelFrames.show', ['date' => '2027-01-14', 'time' => '07:00']));

    $folder = new RenderedFrame('time-travel/2027-01-14/0700');
    $folder->writeSnapshot($this->renders[0]['snapshot']);

    Storage::disk('frames')->put("{$folder->directory}/ink-adapted.png", 'png');

    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '07:00']))
        ->assertSee('/preview/files/time-travel/2027-01-14/0700/ink-adapted.png', false)
        ->assertDontSee('/preview/time-travel/frame?', false);

    Storage::disk('frames')->put("{$folder->directory}/snapshot.json", '{}');

    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '07:00']))
        ->assertDontSee('/preview/files/time-travel/2027-01-14/0700/ink-adapted.png', false)
        ->assertSee('/preview/time-travel/frame?', false);
});

it('draws the band and the other widgets in the adapted ink colours of the frame picture', function () {
    $sheet = $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '18:00']))->viewData('sheet');

    expect($sheet)->not->toContain('#000000')
        ->and($sheet)->not->toContain('%23000000')
        ->and($sheet)->toContain('#2F3B4D')
        ->and($sheet)->toContain('data-widget="datum"')
        ->and($sheet)->toContain('data-widget="weer"');
});

it('shows the moment the panel shows now without a choice', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show'))
        ->assertOk()
        ->assertSee('Tuesday 8 December 2026, 15:00');
});

it('refuses a date or a time that does not exist', function (array $query) {
    $this->get(route('preview.timeTravel.show', $query))->assertSessionHasErrors();
})->with([
    [['date' => '2027-02-30']],
    [['date' => 'tomorrow']],
    [['time' => '25:00']],
    [['time' => 'noon']],
]);

it('says when the six weeks run past the stored events', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show', ['date' => '2027-05-20', 'time' => '09:00']))
        ->assertOk()
        ->assertSee('Events are stored up to Mon 7 Jun 2027. Days from then on show only public holidays and birthdays.');

    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '09:00']))
        ->assertOk()
        ->assertDontSee('Events are stored up to');
});

it('says when the six weeks start before the refreshed range', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show', ['date' => '2026-11-20', 'time' => '09:00']))
        ->assertOk()
        ->assertSee('Days before Mon 30 Nov 2026 are no longer refreshed.');
});

it('says when the calendars were never refreshed or are missing', function () {
    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '15:00']))
        ->assertSee('No calendar was refreshed yet, so the frame shows only public holidays and birthdays.');

    writeConfigFile('timezone: Europe/Brussels');

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '15:00']))
        ->assertSee('config.yaml lists no calendars, so the frame shows only public holidays and birthdays.');
});

it('is in the preview navigation', function () {
    $this->get(route('preview.index'))->assertSee(route('preview.timeTravel.show'), false);
});

it('shows the date card of that day without storing it, and where it comes from', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show', ['date' => '2027-03-28', 'time' => '10:00']))
        ->assertOk()
        ->assertViewHas('sheet', fn (string $sheet) => str_contains($sheet, 'Card pasen. The card the rules give without weather.'));

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2027-03-28', 'time' => '10:00']));

    expect($this->renders[0]['snapshot']->dateCard->decoration)->toBe('pasen')
        ->and(DateCard::query()->count())->toBe(0);
});

it('replays the device frame the panel showed at a past moment, with its weather and scores', function () {
    $stored = app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 14:00'));
    $stored->widgets[0]->value = '4°';
    RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00'))->writeSnapshot($stored);
    RenderedFrame::forButtonPress(brussels('2026-12-08 14:31:12'))->writeSnapshot($stored);

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '15:00']))
        ->assertOk()
        ->assertSee('The device frame <code>device/2026-12-08/143112-button</code>', false)
        ->assertSee('Zon')
        ->assertDontSee('No calendar was refreshed yet');

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2026-12-08', 'time' => '15:00']));

    expect($this->renders[0]['snapshot']->widgets[0]->value)->toBe('4°');
});

it('shows the picture the device frame stored without rendering it again', function () {
    $device = RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00'));
    $device->writeSnapshot(app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 14:00')));
    Storage::disk('frames')->put("{$device->directory}/ink-adapted.png", 'png');

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '15:00']))
        ->assertOk()
        ->assertSee('/preview/files/device/2026-12-08/1400/ink-adapted.png', false)
        ->assertDontSee('/preview/time-travel/frame?', false);

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2026-12-08', 'time' => '15:00']))
        ->assertRedirectContains('/preview/files/device/2026-12-08/1400/ink-adapted.png');

    expect($this->renders)->toBeEmpty();
});

it('builds a frame without weather where no device frame covers the moment', function () {
    RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00'))->writeSnapshot(app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 14:00')));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '13:00']))
        ->assertOk()
        ->assertSee('No device frame covers this moment');

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '17:00']))
        ->assertOk()
        ->assertSee('This moment is after now and no frame was rendered ahead for it');

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2026-12-08', 'time' => '17:00']));

    expect($this->renders[0]['snapshot']->widgets[0]->value)->toBe('–')
        ->and($this->renders[0]['snapshot']->weatherReport)->toBeNull();
});

it('replays a frame rendered ahead for exactly that slot', function () {
    RenderedFrame::forDeviceSlot(brussels('2026-12-08 16:00'))->writeSnapshot(app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 16:00')));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '16:00']))
        ->assertSee('The device frame <code>device/2026-12-08/1600</code>', false);
});

it('steps through the slots of the schedule and the button presses between them', function () {
    storeTimeTravelDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00')), brussels('2026-12-08 14:00'));
    storeTimeTravelDeviceFrame(RenderedFrame::forButtonPress(brussels('2026-12-08 14:31:12')), brussels('2026-12-08 14:31:12'));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '14:00']))
        ->assertViewHas('previous', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 13:00')))
        ->assertViewHas('next', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 14:31:12')))
        ->assertSee(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '14:31:12']));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '14:31:12']))
        ->assertOk()
        ->assertSee('Tuesday 8 December 2026, 14:31:12')
        ->assertSee('Button press.')
        ->assertViewHas('previous', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 14:00')))
        ->assertViewHas('next', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 15:00')));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '23:00']))
        ->assertViewHas('next', fn ($moment) => $moment->at->equalTo(brussels('2026-12-09 07:00')));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-09', 'time' => '03:00']))
        ->assertViewHas('previous', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 23:00')))
        ->assertViewHas('next', fn ($moment) => $moment->at->equalTo(brussels('2026-12-09 07:00')));
});

it('jumps to the moments where the picture changes', function () {
    storeTimeTravelDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00')), brussels('2026-12-08 14:00'), [
        timeTravelCandidate(WidgetKind::Weather, 100),
        timeTravelCandidate(WidgetKind::Sun, 25),
        timeTravelCandidate(WidgetKind::Moon, 20),
        timeTravelCandidate(WidgetKind::Daylight, 15),
    ], photo: 'een.jpg');

    storeTimeTravelDeviceFrame(RenderedFrame::forButtonPress(brussels('2026-12-08 14:31:12')), brussels('2026-12-08 14:31:12'), [
        timeTravelCandidate(WidgetKind::Weather, 100),
        timeTravelCandidate(WidgetKind::Rain, 85),
        timeTravelCandidate(WidgetKind::Sun, 25),
        timeTravelCandidate(WidgetKind::Moon, 20),
        timeTravelCandidate(WidgetKind::Daylight, 15),
    ], photo: 'een.jpg');

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '14:00']))
        ->assertViewHas('nextChange', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 14:31:12')) && $moment->changes === ['band +Regen −Daglicht']);

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '15:00']))
        ->assertSee('Same picture as the moment before.')
        ->assertViewHas('previousChange', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 14:31:12')))
        ->assertViewHas('nextChange', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 16:00')) && in_array('built, no device frame', $moment->changes, true));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '14:31:12']))
        ->assertSee('Changed here:')
        ->assertViewHas('previousChange', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 14:00')));
});

it('skips the hours of a built day that look the same, to the next day', function () {
    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '10:00']))
        ->assertViewHas('nextChange', fn ($moment) => $moment->at->equalTo(brussels('2027-01-15 07:00')) && in_array('new day', $moment->changes, true))
        ->assertViewHas('previousChange', fn ($moment) => $moment->at->equalTo(brussels('2027-01-14 07:00')));
});

it('a new photo between two device frames is a change, the stand in photo of a built moment is not', function () {
    $candidates = [timeTravelCandidate(WidgetKind::Weather, 100), timeTravelCandidate(WidgetKind::Sun, 25), timeTravelCandidate(WidgetKind::Moon, 20), timeTravelCandidate(WidgetKind::Daylight, 15)];

    storeTimeTravelDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-08 13:00')), brussels('2026-12-08 13:00'), $candidates, photo: 'een.jpg');
    storeTimeTravelDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00')), brussels('2026-12-08 14:00'), $candidates, photo: 'twee.jpg');

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '13:00']))
        ->assertViewHas('nextChange', fn ($moment) => $moment->at->equalTo(brussels('2026-12-08 14:00')) && $moment->changes === ['photo']);
});

it('explains every widget: the band, the near misses first, then why the others had nothing', function () {
    $moment = brussels('2026-12-08 14:00');

    storeTimeTravelDeviceFrame(RenderedFrame::forDeviceSlot($moment), $moment, [
        timeTravelCandidate(WidgetKind::Weather, 100),
        timeTravelCandidate(WidgetKind::Warning, 95),
        timeTravelCandidate(WidgetKind::Rain, 85),
        timeTravelCandidate(WidgetKind::Wind, 74),
        timeTravelCandidate(WidgetKind::Pollen, 79),
        timeTravelCandidate(WidgetKind::Birthday, 75),
        timeTravelCandidate(WidgetKind::Moon, 35),
        timeTravelCandidate(WidgetKind::Sun, 25),
        timeTravelCandidate(WidgetKind::Daylight, 15),
    ], previous: [WidgetKind::Wind], weather: new WeatherReport(fetchedAt: $moment->subMinutes(5), current: new CurrentWeather(8, windSpeed: 15, uvIndex: 2)));

    $response = $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '14:00']))
        ->assertOk()
        ->assertSee('Lost on score (5)')
        ->assertSee('Nothing to show (7)');

    $byKind = sheetVerdicts($response->viewData('sheet'));

    expect(array_keys($byKind))->toBe([
        'weer', 'waarschuwing', 'regen', 'wind',
        'pollen', 'jarig', 'maan', 'zon', 'daglicht',
        'zonkracht', 'morgen', 'batterij', 'lucht', 'afval', 'boodschappen', 'vanavond',
    ])
        ->and($byKind['weer']['outcome'])->toBe(WidgetOutcome::Pinned)
        ->and($byKind['wind']['reason'])->toBe('Scored 74, plus 5 because the previous frame showed it: 79. Place 3 of 3. Without the bonus Pollen (79) would have taken its place.')
        ->and($byKind['pollen']['reason'])->toBe('Tied with Wind at 79. Wind was on the previous frame, so it stays.')
        ->and($byKind['jarig']['reason'])->toBe('Scored 75, more than Wind (74). But Wind was on the previous frame and keeps its place with the stability bonus: 74 + 5 = 79.')
        ->and($byKind['maan']['reason'])->toBe('44 points short of Wind (79), the lowest widget in the band.')
        ->and($byKind['maan']['outcome'])->toBe(WidgetOutcome::ScoreTooLow)
        ->and($byKind['zonkracht']['outcome'])->toBe(WidgetOutcome::BelowThreshold)
        ->and($byKind['zonkracht']['reason'])->toBe('UV index at most 2 for the rest of today. It shows from 6.')
        ->and($byKind['morgen']['outcome'])->toBe(WidgetOutcome::OutsideItsTime)
        ->and($byKind['morgen']['reason'])->toBe('Shows from 17:00.')
        ->and($byKind['batterij']['outcome'])->toBe(WidgetOutcome::NothingToReport)
        ->and($byKind['lucht']['outcome'])->toBe(WidgetOutcome::NoData)
        ->and($byKind['afval']['outcome'])->toBe(WidgetOutcome::SourceMissing)
        ->and($byKind['afval']['reason'])->toBe('The device frame had no garbage collections: the source failed or its answer was too old.')
        ->and($byKind['vanavond']['outcome'])->toBe(WidgetOutcome::NotConnected);
});

it('says a built frame has no sources, and why the weather widgets are missing', function () {
    $response = $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '18:00']));

    $byKind = sheetVerdicts($response->viewData('sheet'));

    expect($byKind['regen']['outcome'])->toBe(WidgetOutcome::SourceMissing)
        ->and($byKind['regen']['reason'])->toBe('Built frames have no weather: only a device frame asks for it.')
        ->and($byKind['morgen']['outcome'])->toBe(WidgetOutcome::SourceMissing)
        ->and($byKind['batterij']['reason'])->toBe('Built frames have no battery voltage: only a device frame asks for it.')
        ->and($byKind['jarig']['reason'])->toBe('Nobody in the list has a birthday today.')
        ->and($byKind['zon']['outcome'])->toBe(WidgetOutcome::Won);
});

it('says when a device frame was stored before the scores were kept', function () {
    storeTimeTravelDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00')), brussels('2026-12-08 14:00'));

    $frame = RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00'));
    $snapshot = $frame->snapshot();
    $snapshot->candidates = [];
    $frame->writeSnapshot($snapshot);

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '14:00']))
        ->assertSee('This device frame was stored before the server kept scores')
        ->assertViewHas('sheet', fn (string $sheet) => str_contains($sheet, 'This device frame has no scores'));
});
