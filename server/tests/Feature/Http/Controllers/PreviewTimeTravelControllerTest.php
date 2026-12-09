<?php

use App\Frame\Actions\GatherFrameDataAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Data\FrameData;
use App\Frame\Rendering\RenderedFrame;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use App\Models\DateCard;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

it('renders the frame of the chosen date and hour from the stored events', function () {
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
        ->assertSee('The frame for Thursday 14 January 2027, 07:00 (Europe/Brussels).')
        ->assertSee('time-travel/2027-01-14/0700/ink-adapted.png', false)
        ->assertSee('value="2027-01-14"', false)
        ->assertSee('<option value="7" selected>07:00</option>', false)
        ->assertSee(route('preview.timeTravel.show', ['date' => '2027-01-21', 'hour' => 7]));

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

it('shows the current hour without a choice', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show'))
        ->assertOk()
        ->assertSee('The frame for Tuesday 8 December 2026, 15:00');
});

it('refuses a date or an hour that does not exist', function (array $query) {
    $this->get(route('preview.timeTravel.show', $query))->assertSessionHasErrors();
})->with([
    [['date' => '2027-02-30']],
    [['date' => 'tomorrow']],
    [['hour' => 24]],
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
    $this->get(route('preview.timeTravel.show'))
        ->assertSee('No calendar was refreshed yet, so the frame shows only public holidays and birthdays.');

    writeConfigFile('timezone: Europe/Brussels');

    $this->get(route('preview.timeTravel.show'))
        ->assertSee('config.yaml lists no calendars, so the frame shows only public holidays and birthdays.');
});

it('is in the preview navigation', function () {
    $this->get(route('preview.index'))->assertSee(route('preview.timeTravel.show'), false);
});

it('shows the date card of that day without storing it', function () {
    storeRefreshedCalendar();

    $this->get(route('preview.timeTravel.show', ['date' => '2027-03-28', 'hour' => 10]))->assertOk();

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
        ->assertSee('This replays the device frame <code>device/2026-12-08/143112-button</code>', false)
        ->assertSee('Zon')
        ->assertDontSee('No calendar was refreshed yet');

    expect($this->renders[0]['snapshot']->widgets[0]->value)->toBe('4°');
});

it('builds a frame without weather where no device frame covers the moment', function () {
    RenderedFrame::forDeviceSlot(brussels('2026-12-08 14:00'))->writeSnapshot(app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 14:00')));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'hour' => 13]))
        ->assertOk()
        ->assertSee('No device frame covers this moment');

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'hour' => 17]))
        ->assertOk()
        ->assertSee('No device frame covers this moment');

    expect($this->renders[0]['snapshot']->widgets[0]->value)->toBe('–')
        ->and($this->renders[0]['snapshot']->weatherReport)->toBeNull();
});

it('replays a frame rendered ahead for exactly that slot', function () {
    RenderedFrame::forDeviceSlot(brussels('2026-12-08 16:00'))->writeSnapshot(app(GatherFrameDataAction::class)->execute(brussels('2026-12-08 16:00')));

    $this->get(route('preview.timeTravel.show', ['date' => '2026-12-08', 'hour' => 16]))
        ->assertSee('This replays the device frame <code>device/2026-12-08/1600</code>', false);
});
