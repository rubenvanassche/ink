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
use App\Models\Calendar;
use App\Models\CalendarEvent;
use App\Models\DateCard;
use App\Preview\TimeTravel\WidgetOutcome;
use App\Preview\TimeTravel\WidgetVerdict;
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
        ->andReturnUsing(function (string $slug, array $options = [], ?string $photo = null, bool $fresh = false, ?array $outputs = null, $updatedAt = null, ?RenderedFrame $into = null, ?FrameData $snapshot = null) {
            $this->renders[] = ['into' => $into, 'snapshot' => $snapshot];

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

/** @return array<string, WidgetVerdict> */
function verdictsByKind(array $verdicts): array
{
    return collect($verdicts)->keyBy(fn (WidgetVerdict $verdict) => $verdict->kind->value)->all();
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

    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'hour' => 7]))
        ->assertOk()
        ->assertSee('Thursday 14 January 2027, 07:00')
        ->assertSee(route('preview.timeTravelFrames.show', ['date' => '2027-01-14', 'time' => '07:00', 'file' => 'ink-adapted.png']))
        ->assertSee('value="2027-01-14"', false)
        ->assertSee('value="07:00"', false)
        ->assertSee(route('preview.timeTravel.show', ['date' => '2027-01-21', 'time' => '07:00']));

    expect($this->renders)->toBe([]);

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2027-01-14', 'time' => '07:00', 'file' => 'ink-adapted.png']))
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

it('links the pictures directly once they are rendered for the same data', function () {
    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '07:00']));

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2027-01-14', 'time' => '07:00', 'file' => 'screen.png']));

    $folder = new RenderedFrame('time-travel/2027-01-14/0700');
    $folder->writeSnapshot($this->renders[0]['snapshot']);
    $folder->writeDetails(['photo_tuning' => 'careful']);

    foreach (['screen.png', 'ink.png', 'ink-adapted.png', 'screen-half.png', 'ink-half.png', 'ink-adapted-half.png'] as $file) {
        Storage::disk('frames')->put("{$folder->directory}/{$file}", 'png');
    }

    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '07:00']))
        ->assertSee('/preview/files/time-travel/2027-01-14/0700/ink-adapted.png', false)
        ->assertDontSee('/preview/time-travel/frame?', false);

    $folder->writeDetails([]);

    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '07:00']))
        ->assertDontSee('/preview/files/time-travel/2027-01-14/0700/ink-adapted.png', false)
        ->assertSee('/preview/time-travel/frame?', false);
});

it('makes the half size copy of a picture for the scaled frame, averaged in linear light', function () {
    $folder = new RenderedFrame('time-travel/2027-01-14/0700');
    $picture = imagecreatetruecolor(4, 4);
    imagefilledrectangle($picture, 0, 0, 3, 3, 0xFFFFFF);
    imagesetpixel($picture, 0, 0, 0x000000);
    imagesetpixel($picture, 1, 1, 0x000000);
    Storage::disk('frames')->makeDirectory($folder->directory);
    imagepng($picture, $folder->path('ink-adapted.png'));

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2027-01-14', 'time' => '07:00', 'file' => 'ink-adapted-half.png']))
        ->assertRedirectContains('/preview/files/time-travel/2027-01-14/0700/ink-adapted-half.png');

    $half = imagecreatefrompng($folder->path('ink-adapted-half.png'));

    expect([imagesx($half), imagesy($half)])->toBe([2, 2])
        ->and(imagecolorat($half, 0, 0) & 0xFF)->toBe(188)
        ->and(imagecolorat($half, 1, 0) & 0xFF)->toBe(255);
});

it('draws the band and the other widgets in the adapted ink colours of the frame picture', function () {
    $response = $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '18:00']));

    foreach (['bandSheet', 'lostSheet', 'absentSheet'] as $sheet) {
        expect($response->viewData($sheet))->not->toContain('#000000')
            ->and($response->viewData($sheet))->not->toContain('%23000000')
            ->and($response->viewData($sheet))->toContain('#2F3B4D');
    }

    expect($response->viewData('bandSheet'))->toContain('data-widget="datum"')
        ->and($response->viewData('bandSheet'))->toContain('data-widget="weer"');
});

it('refuses a picture the page does not render', function () {
    $this->get(route('preview.timeTravelFrames.show', ['date' => '2027-01-14', 'time' => '07:00', 'file' => 'frame.bin']))
        ->assertSessionHasErrors('file');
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
    [['hour' => 24]],
    [['time' => '25:00']],
    [['time' => 'noon']],
]);

it('says when the six weeks run past the stored events', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show', ['date' => '2027-05-20', 'hour' => 9]))
        ->assertOk()
        ->assertSee('Events are stored up to Mon 7 Jun 2027. Days from then on show only public holidays and birthdays.');

    $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'hour' => 9]))
        ->assertOk()
        ->assertDontSee('Events are stored up to');
});

it('says when the six weeks start before the refreshed range', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show', ['date' => '2026-11-20', 'hour' => 9]))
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

it('shows the date card of that day without storing it, and the rule that chose it', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show', ['date' => '2027-03-28', 'hour' => 10]))
        ->assertOk()
        ->assertViewHas('dateCardReason', fn (string $reason) => str_starts_with($reason, 'Pasen. Rule pasen, priority'));

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2027-03-28', 'time' => '10:00', 'file' => 'screen.png']));

    expect($this->renders[0]['snapshot']->dateCard->decoration)->toBe('pasen')
        ->and(DateCard::query()->count())->toBe(0);
});

it('replays the device frame the panel showed at a past moment, with its weather and scores', function () {
    $stored = app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 14:00'));
    $stored->widgets[0]->value = '4°';
    RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00'))->writeSnapshot($stored);
    RenderedFrame::forButtonPress(brussels('2026-12-08 14:31:12'))->writeSnapshot($stored);

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'hour' => 15]))
        ->assertOk()
        ->assertSee('The device frame <code>device/2026-12-08/143112-button</code>', false)
        ->assertSee('Zon')
        ->assertDontSee('No calendar was refreshed yet');

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2026-12-08', 'time' => '15:00', 'file' => 'ink.png']));

    expect($this->renders[0]['snapshot']->widgets[0]->value)->toBe('4°');
});

it('builds a frame without weather where no device frame covers the moment', function () {
    RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00'))->writeSnapshot(app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 14:00')));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'hour' => 13]))
        ->assertOk()
        ->assertSee('No device frame covers this moment');

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'hour' => 17]))
        ->assertOk()
        ->assertSee('This moment is after now and no frame was rendered ahead for it');

    $this->get(route('preview.timeTravelFrames.show', ['date' => '2026-12-08', 'time' => '17:00', 'file' => 'ink.png']));

    expect($this->renders[0]['snapshot']->widgets[0]->value)->toBe('–')
        ->and($this->renders[0]['snapshot']->weatherReport)->toBeNull();
});

it('replays a frame rendered ahead for exactly that slot', function () {
    RenderedFrame::forDeviceSlot(brussels('2026-12-08 16:00'))->writeSnapshot(app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 16:00')));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'hour' => 16]))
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

    $verdicts = $response->viewData('verdicts');
    $byKind = verdictsByKind($verdicts);

    expect(collect($verdicts)->map(fn (WidgetVerdict $verdict) => $verdict->kind->value)->all())->toBe([
        'weer', 'waarschuwing', 'regen', 'wind',
        'pollen', 'jarig', 'maan', 'zon', 'daglicht',
        'zonkracht', 'morgen', 'batterij', 'lucht', 'afval', 'boodschappen', 'vanavond',
    ])
        ->and($byKind['weer']->outcome)->toBe(WidgetOutcome::Pinned)
        ->and($byKind['wind']->reason)->toBe('Scored 74, plus 5 because the previous frame showed it: 79. Place 3 of 3. Without the bonus Pollen (79) would have taken its place.')
        ->and($byKind['pollen']->reason)->toBe('Tied with Wind at 79. Wind was on the previous frame, so it stays.')
        ->and($byKind['pollen']->shortBy)->toBe(0)
        ->and($byKind['jarig']->reason)->toBe('Scored 75, more than Wind (74). But Wind was on the previous frame and keeps its place with the stability bonus: 74 + 5 = 79.')
        ->and($byKind['maan']->reason)->toBe('44 points short of Wind (79), the lowest widget in the band.')
        ->and($byKind['maan']->outcome)->toBe(WidgetOutcome::ScoreTooLow)
        ->and($byKind['zonkracht']->outcome)->toBe(WidgetOutcome::BelowThreshold)
        ->and($byKind['zonkracht']->reason)->toBe('UV index at most 2 for the rest of today. It shows from 6.')
        ->and($byKind['morgen']->outcome)->toBe(WidgetOutcome::OutsideItsTime)
        ->and($byKind['morgen']->reason)->toBe('Shows from 17:00.')
        ->and($byKind['batterij']->outcome)->toBe(WidgetOutcome::NothingToReport)
        ->and($byKind['lucht']->outcome)->toBe(WidgetOutcome::NoData)
        ->and($byKind['afval']->outcome)->toBe(WidgetOutcome::SourceMissing)
        ->and($byKind['afval']->reason)->toBe('The device frame had no garbage collections: the source failed or its answer was too old.')
        ->and($byKind['vanavond']->outcome)->toBe(WidgetOutcome::NotConnected)
        ->and($response->viewData('lostSheet'))->toContain('data-widget="pollen"')
        ->and($response->viewData('absentSheet'))->toContain('data-widget="zonkracht"');
});

it('says a built frame has no sources, and why the weather widgets are missing', function () {
    $response = $this->get(route('preview.timeTravel.show', ['date' => '2027-01-14', 'time' => '18:00']));

    $byKind = verdictsByKind($response->viewData('verdicts'));

    expect($byKind['regen']->outcome)->toBe(WidgetOutcome::SourceMissing)
        ->and($byKind['regen']->reason)->toBe('Built frames have no weather: this page never asks Home Assistant.')
        ->and($byKind['morgen']->outcome)->toBe(WidgetOutcome::SourceMissing)
        ->and($byKind['batterij']->reason)->toBe('Only a device frame knows the battery voltage.')
        ->and($byKind['jarig']->reason)->toBe('Nobody in the list has a birthday today.')
        ->and($byKind['zon']->outcome)->toBe(WidgetOutcome::Won);
});

it('says when a device frame was stored before the scores were kept', function () {
    storeTimeTravelDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00')), brussels('2026-12-08 14:00'));

    $frame = RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00'));
    $snapshot = $frame->snapshot();
    $snapshot->candidates = [];
    $frame->writeSnapshot($snapshot);

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'time' => '14:00']))
        ->assertSee('This device frame has no scores')
        ->assertViewHas('verdicts', []);
});
