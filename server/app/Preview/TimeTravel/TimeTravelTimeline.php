<?php

namespace App\Preview\TimeTravel;

use App\Device\DeviceFrames;
use App\Device\SlotSchedule;
use App\Frame\Actions\ChooseBandAction;
use App\Frame\Actions\ChooseDateCardAction;
use App\Frame\Actions\GatherWidgetCandidatesAction;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Widgets\WidgetContext;
use App\Models\DateCard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/*
 * The moments the time travel page steps through: every slot of the schedule and every stored
 * device frame that starts between them (a button press). For each moment it knows which device
 * frame the page replays, and what changed in the picture since the moment before: the day,
 * the date card, the widgets of the band or the photo. It never renders: a replayed moment
 * reads the snapshot of its device frame, and a built moment depends on its day only (without
 * weather, shopping list and garbage the band holds Weer, Zon, Maan, Daglicht and Jarig, which
 * all score per day), so one day costs one gathering of candidates.
 */
class TimeTravelTimeline
{
    protected int $searchDays = 8;

    /** @var array<string, Collection<int, TimelineMoment>> */
    protected array $moments = [];

    /** @var array<string, Collection<int, TimelineMoment>> */
    protected array $days = [];

    /** @var array<string, array{band: array<int, string>, dateCard: array<string, ?string>, photo: ?string}> */
    protected array $pictures = [];

    public function __construct(
        protected DeviceFrames $deviceFrames,
        protected GatherWidgetCandidatesAction $gatherWidgetCandidates,
        protected ChooseBandAction $chooseBand,
        protected ChooseDateCardAction $chooseDateCard,
    ) {}

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('frame.schedule.timezone'));
    }

    /*
     * The device frame the panel showed at `$moment`. A moment after now only replays the frame
     * rendered ahead for exactly its slot; the frame of an earlier slot may still change.
     */
    public function replayedAt(CarbonImmutable $moment): ?RenderedFrame
    {
        $replayed = $this->deviceFrames->shownAt($moment);

        if ($moment->greaterThan($this->now()) && $replayed?->directory !== RenderedFrame::forDeviceSlot($moment)->directory) {
            return null;
        }

        return $replayed;
    }

    /**
     * The moments of a local day, earliest first, each with what changed since the one before.
     *
     * @return Collection<int, TimelineMoment>
     */
    public function day(CarbonImmutable $day): Collection
    {
        $day = $day->setTimezone(config('frame.schedule.timezone'))->startOfDay();
        $key = $day->format('Y-m-d');

        if (isset($this->days[$key])) {
            return $this->days[$key];
        }

        $previous = $this->momentsOn($day->subDay())->last();

        return $this->days[$key] = $this->momentsOn($day)->map(function (TimelineMoment $moment) use (&$previous) {
            $changed = new TimelineMoment(
                $moment->at,
                $moment->isSlot,
                $moment->replayed,
                $moment->startsFrame,
                $this->changes($previous, $moment),
            );

            $previous = $moment;

            return $changed;
        });
    }

    /**
     * Monday to Sunday of the week of `$moment`.
     *
     * @return array<string, Collection<int, TimelineMoment>>
     */
    public function week(CarbonImmutable $moment): array
    {
        $monday = $moment->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();

        return collect(range(0, 6))
            ->mapWithKeys(fn (int $offset) => [$monday->addDays($offset)->format('Y-m-d') => $this->day($monday->addDays($offset))])
            ->all();
    }

    /*
     * The moment whose picture the panel showed at `$moment`: the latest one at or before it.
     */
    public function atOrBefore(CarbonImmutable $moment): TimelineMoment
    {
        return $this->day($moment)->last(fn (TimelineMoment $candidate) => $candidate->at->lessThanOrEqualTo($moment))
            ?? $this->day($moment->subDay())->last();
    }

    public function previous(CarbonImmutable $moment): TimelineMoment
    {
        return $this->day($moment)->last(fn (TimelineMoment $candidate) => $candidate->at->lessThan($moment))
            ?? $this->day($moment->subDay())->last();
    }

    public function next(CarbonImmutable $moment): TimelineMoment
    {
        return $this->day($moment)->first(fn (TimelineMoment $candidate) => $candidate->at->greaterThan($moment))
            ?? $this->day($moment->addDay())->first();
    }

    /*
     * The first moment after `$moment` where the picture changes.
     */
    public function nextChange(CarbonImmutable $moment): ?TimelineMoment
    {
        foreach (range(0, $this->searchDays) as $offset) {
            $change = $this->day($moment->addDays($offset))
                ->first(fn (TimelineMoment $candidate) => $candidate->isChange() && $candidate->at->greaterThan($moment));

            if ($change !== null) {
                return $change;
            }
        }

        return null;
    }

    /*
     * The latest moment before `$moment` where the picture changed. From inside a stretch of
     * equal pictures that is the moment the stretch began.
     */
    public function previousChange(CarbonImmutable $moment): ?TimelineMoment
    {
        foreach (range(0, $this->searchDays) as $offset) {
            $change = $this->day($moment->subDays($offset))
                ->last(fn (TimelineMoment $candidate) => $candidate->isChange() && $candidate->at->lessThan($moment));

            if ($change !== null) {
                return $change;
            }
        }

        return null;
    }

    /** @return Collection<int, TimelineMoment> */
    protected function momentsOn(CarbonImmutable $day): Collection
    {
        $local = $day->setTimezone(config('frame.schedule.timezone'))->startOfDay();
        $key = $local->format('Y-m-d');

        if (isset($this->moments[$key])) {
            return $this->moments[$key];
        }

        $starts = $this->deviceFrames->startingOn($local);

        $slots = SlotSchedule::fromConfig()->slotsOn($local);

        $others = $starts->reject(fn (CarbonImmutable $start) => $slots->contains(fn (CarbonImmutable $slot) => $slot->equalTo($start)));

        return $this->moments[$key] = $slots
            ->map(fn (CarbonImmutable $slot) => [$slot, true])
            ->concat($others->values()->map(fn (CarbonImmutable $start) => [$start, false]))
            ->sortBy(fn (array $moment) => $moment[0]->getTimestamp())
            ->values()
            ->map(function (array $moment) use ($starts) {
                [$at, $isSlot] = $moment;

                $replayed = $this->replayedAt($at)?->directory;

                return new TimelineMoment(
                    $at,
                    $isSlot,
                    $replayed,
                    startsFrame: $replayed !== null && $starts->has($replayed) && $starts[$replayed]->equalTo($at),
                );
            });
    }

    /** @return array<int, string> */
    protected function changes(?TimelineMoment $before, TimelineMoment $moment): array
    {
        if ($before === null) {
            return [];
        }

        if ($before->replayed !== null && $before->replayed === $moment->replayed) {
            return [];
        }

        $old = $this->picture($before);
        $new = $this->picture($moment);

        $changes = [];

        if ($old['dateCard'] !== $new['dateCard']) {
            $changes[] = [$old['dateCard']['day'], $old['dateCard']['month']] === [$new['dateCard']['day'], $new['dateCard']['month']] ? 'date card' : 'new day';
        }

        $added = array_diff($new['band'], $old['band']);
        $removed = array_diff($old['band'], $new['band']);

        if ($added !== [] || $removed !== []) {
            $changes[] = trim('band '.collect($added)->map(fn (string $title) => "+{$title}")->implode(' ').' '.collect($removed)->map(fn (string $title) => "−{$title}")->implode(' '));
        }

        if ($old['photo'] !== null && $new['photo'] !== null && $old['photo'] !== $new['photo']) {
            $changes[] = 'photo';
        }

        if (($before->replayed === null) !== ($moment->replayed === null)) {
            $changes[] = $moment->replayed === null ? 'built, no device frame' : 'device frame';
        }

        return $changes;
    }

    /**
     * What decides the picture: the titles of the band, the date card and the photo. The photo
     * of a built moment is a stand in that rotates every hour, so it does not count.
     *
     * @return array{band: array<int, string>, dateCard: array<string, ?string>, photo: ?string}
     */
    protected function picture(TimelineMoment $moment): array
    {
        $key = $moment->replayed ?? "built/{$moment->at->format('Y-m-d')}";

        return $this->pictures[$key] ??= $moment->replayed === null
            ? $this->builtPicture($moment->at)
            : $this->replayedPicture($moment->replayed);
    }

    /** @return array{band: array<int, string>, dateCard: array<string, ?string>, photo: ?string} */
    protected function replayedPicture(string $directory): array
    {
        $snapshot = json_decode(Storage::disk('frames')->get("{$directory}/snapshot.json"), true);

        return [
            'band' => collect($snapshot['widgets'])->pluck('title')->all(),
            'dateCard' => $snapshot['dateCard'],
            'photo' => $snapshot['photo'],
        ];
    }

    /** @return array{band: array<int, string>, dateCard: array<string, ?string>, photo: ?string} */
    protected function builtPicture(CarbonImmutable $moment): array
    {
        $candidates = $this->chooseBand->execute($this->gatherWidgetCandidates->execute(new WidgetContext($moment)));

        $card = DateCard::forDay($moment)?->card() ?? $this->chooseDateCard->execute($moment)->card();

        return [
            'band' => collect(ChooseBandAction::columns($candidates))->map(fn (WidgetCandidateData $candidate) => $candidate->widget->title)->all(),
            'dateCard' => $card->toArray(),
            'photo' => null,
        ];
    }
}
