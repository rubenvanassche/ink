<?php

namespace App\Http\Controllers;

use App\Calendar\Actions\GatherCalendarStatusAction;
use App\Calendar\CalendarStatus;
use App\Device\DeviceFrames;
use App\Frame\Actions\GatherFrameDataAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
 * The frame for any date and hour. For a moment in the past that a device frame covered, it
 * replays the snapshot of that frame, so it shows exactly what the panel showed; a moment
 * after now only replays the frame of exactly that slot, rendered ahead. Otherwise it
 * builds the frame from the stored events, without weather (Weer shows empty values and only
 * the widgets that need no source appear) and with the fake photo.
 */
class PreviewTimeTravelController extends Controller
{
    public function show(
        Request $request,
        GatherFrameDataAction $gatherFrameData,
        DeviceFrames $deviceFrames,
        GatherCalendarStatusAction $gatherCalendarStatus,
        RenderFrameAction $renderFrame,
    ): View {
        $timezone = config('frame.schedule.timezone');

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'hour' => ['nullable', 'integer', 'between:0,23'],
        ]);

        $now = CarbonImmutable::now($timezone);

        $moment = CarbonImmutable::parse($validated['date'] ?? $now->format('Y-m-d'), $timezone)
            ->setTime((int) ($validated['hour'] ?? $now->hour), 0);

        $replayed = $deviceFrames->shownAt($moment);

        if ($moment->greaterThan($now) && $replayed?->directory !== RenderedFrame::forDeviceSlot($moment)->directory) {
            $replayed = null;
        }

        $frame = $replayed?->snapshot() ?? $gatherFrameData->execute($moment);

        set_time_limit(0);

        $rendered = $renderFrame->execute(
            $frame->slug,
            outputs: [RenderOutput::Screen, RenderOutput::Ink, RenderOutput::InkAdapted],
            updatedAt: $frame->updatedAt,
            into: new RenderedFrame("time-travel/{$moment->format('Y-m-d')}/{$moment->format('Hi')}"),
            snapshot: $frame,
        );

        $from = $moment->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();

        return view('preview.time-travel', [
            'moment' => $moment,
            'rendered' => $rendered,
            'frame' => $frame,
            'replayed' => $replayed,
            'notes' => $replayed === null ? $this->coverageNotes($gatherCalendarStatus->execute(), $from, $from->addWeeks(6), $now) : [],
        ]);
    }

    /**
     * What the owner needs to know about the stored events behind these six weeks.
     *
     * @param  array<int, CalendarStatus>  $calendars
     * @return array<int, string>
     */
    protected function coverageNotes(array $calendars, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $now): array
    {
        if ($calendars === []) {
            return ['config.yaml lists no calendars, so the frame shows only public holidays and birthdays.'];
        }

        $refreshed = collect($calendars)->filter(fn (CalendarStatus $calendar) => $calendar->refreshedUntil !== null);

        if ($refreshed->isEmpty()) {
            return ['No calendar was refreshed yet, so the frame shows only public holidays and birthdays. Run `php artisan refresh-calendars`.'];
        }

        $notes = [];

        $storedFrom = $refreshed->max(fn (CalendarStatus $calendar) => $calendar->refreshedFrom)->setTimezone($now->timezone);
        $storedUntil = $refreshed->min(fn (CalendarStatus $calendar) => $calendar->refreshedUntil)->setTimezone($now->timezone);

        if ($refreshed->count() < count($calendars)) {
            $notes[] = 'Some calendars were never refreshed, so their events are missing.';
        }

        if ($until->greaterThan($storedUntil)) {
            $notes[] = "Events are stored up to {$storedUntil->format('D j M Y')}. Days from then on show only public holidays and birthdays. The refresh keeps 26 weeks ahead, so this moment will fill in later.";
        }

        if ($from->lessThan($storedFrom)) {
            $notes[] = "Days before {$storedFrom->format('D j M Y')} are no longer refreshed. They show the events as they were stored back then, which may be none.";
        }

        return $notes;
    }
}
