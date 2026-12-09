<?php

namespace App\Http\Controllers;

use App\Frame\Data\Enums\Layer;
use App\Frame\Data\Enums\Theme;
use App\Frame\Data\RenderSettingsData;
use App\Frame\Rendering\RenderOutput;
use App\Http\Requests\TimeTravelRequest;
use App\Models\Calendar;
use App\Preview\TimeTravel\AdaptInkColoursAction;
use App\Preview\TimeTravel\ExplainDateCardAction;
use App\Preview\TimeTravel\ExplainWidgetsAction;
use App\Preview\TimeTravel\GatherTimeTravelFrameAction;
use App\Preview\TimeTravel\TimelineMoment;
use App\Preview\TimeTravel\TimeTravelFrame;
use App\Preview\TimeTravel\TimeTravelTimeline;
use App\Preview\TimeTravel\WidgetVerdict;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;

/*
 * The frame for any moment, the moments around it, and why each widget is or is not in its
 * band. A frame that was not rendered yet renders through PreviewTimeTravelFramesController,
 * so the page and its explanations show at once and the picture follows when Chrome is done.
 */
class PreviewTimeTravelController extends Controller
{
    public function show(
        TimeTravelRequest $request,
        TimeTravelTimeline $timeline,
        GatherTimeTravelFrameAction $gatherFrame,
        ExplainWidgetsAction $explainWidgets,
        ExplainDateCardAction $explainDateCard,
        AdaptInkColoursAction $adaptInkColours,
    ): View {
        $now = $timeline->now();

        $moment = $request->moment($timeline);

        $travel = $gatherFrame->execute($moment);

        $verdicts = $explainWidgets->execute($travel->frame, $travel->isReplayed());

        $from = $moment->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();

        $dateCardReason = $explainDateCard->execute($travel);

        $sheet = [
            'settings' => new RenderSettingsData(Theme::Ink, Layer::Full),
            'cut' => $explainWidgets->cut($travel->frame),
        ];

        $folder = $travel->renderFolder();
        $rendered = $folder->hasOutputs(TimeTravelFrame::outputs())
            && $folder->matchesSnapshot($travel->frame);

        $url = fn (string $file) => $rendered && $folder->has($file) && filemtime($folder->path($file)) >= filemtime($folder->path(TimeTravelFrame::fullFile($file)))
            ? $folder->url($file)
            : route('preview.timeTravelFrames.show', [...TimelineMoment::queryFor($moment), 'file' => $file]);

        return view('preview.time-travel', [
            'moment' => $moment,
            'frameUrls' => collect(TimeTravelFrame::pictures())->map(fn (RenderOutput $output) => $url($output->value))->all(),
            'halfUrls' => collect(TimeTravelFrame::pictures())->map(fn (RenderOutput $output) => $url(TimeTravelFrame::halfFile($output)))->all(),
            'now' => $now,
            'travel' => $travel,
            'frame' => $travel->frame,
            'replayed' => $travel->replayed,
            'current' => $timeline->day($moment)->first(fn (TimelineMoment $candidate) => $candidate->at->equalTo($moment)),
            'previous' => $timeline->previous($moment),
            'next' => $timeline->next($moment),
            'previousChange' => $timeline->previousChange($moment),
            'nextChange' => $timeline->nextChange($moment),
            'week' => $timeline->week($moment),
            'verdicts' => $verdicts,
            'dateCardReason' => $dateCardReason,
            'notes' => $travel->isReplayed() ? [] : $this->coverageNotes(Calendar::ofConfig(), $from, $from->addWeeks(6), $now),
            'bandSheet' => $adaptInkColours->execute(view('time-travel.widgets', [
                ...$sheet,
                'dateCard' => $travel->frame->dateCard,
                'dateCardReason' => $dateCardReason,
                'widgets' => $travel->frame->widgets,
                'verdicts' => collect($verdicts)->filter(fn (WidgetVerdict $verdict) => $verdict->outcome->isShown())->values()->all(),
            ])->render()),
            'lostSheet' => $adaptInkColours->execute(view('time-travel.widgets', [
                ...$sheet,
                'verdicts' => collect($verdicts)->filter(fn (WidgetVerdict $verdict) => $verdict->candidate !== null && ! $verdict->candidate->shown)->values()->all(),
            ])->render()),
            'absentSheet' => $adaptInkColours->execute(view('time-travel.widgets', [
                ...$sheet,
                'verdicts' => collect($verdicts)->filter(fn (WidgetVerdict $verdict) => $verdict->candidate === null)->values()->all(),
            ])->render()),
        ]);
    }

    /**
     * What the owner needs to know about the stored events behind these six weeks.
     *
     * @param  Collection<int, Calendar>  $calendars
     * @return array<int, string>
     */
    protected function coverageNotes(Collection $calendars, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $now): array
    {
        if ($calendars->isEmpty()) {
            return ['config.yaml lists no calendars, so the frame shows only public holidays and birthdays.'];
        }

        $refreshed = $calendars->filter(fn (Calendar $calendar) => $calendar->refreshed_until !== null);

        if ($refreshed->isEmpty()) {
            return ['No calendar was refreshed yet, so the frame shows only public holidays and birthdays. Run `php artisan refresh-calendars`.'];
        }

        $notes = [];

        $storedFrom = $refreshed->max(fn (Calendar $calendar) => $calendar->refreshed_from)->setTimezone($now->timezone);
        $storedUntil = $refreshed->min(fn (Calendar $calendar) => $calendar->refreshed_until)->setTimezone($now->timezone);

        if ($refreshed->count() < $calendars->count()) {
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
