<?php

namespace App\Preview\TimeTravel;

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\FrameData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Garbage\GarbageCollection;
use App\Weather\Beaufort;
use App\Weather\HourForecast;
use App\Weather\PollenReading;
use App\Weather\RainStep;
use App\Weather\WeatherWarning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/*
 * Every widget of the catalogue for one frame, with why it is in the band or not: pinned, won
 * on score, lost on score (with how many points it missed), or why its provider had nothing
 * (below its threshold, outside its hours, nothing to report, no data, a missing source, not
 * connected). The candidates and scores come from the frame itself; the reasons for a widget
 * without a candidate read the same input the providers read (docs/ARCHITECTURE.md section 10)
 * with the thresholds of config.yaml as they are now.
 */
class ExplainWidgetsAction
{
    /** @return array<int, WidgetVerdict> shown first in column order, then the near misses, then the rest */
    public function execute(FrameData $frame, bool $replayed): array
    {
        if ($frame->candidates === []) {
            return [];
        }

        $candidates = collect($frame->candidates)->keyBy(fn (WidgetCandidateData $candidate) => $candidate->kind->value);

        $context = new WidgetContext($frame->updatedAt, $frame->weatherReport, null, $frame->groceryList, $frame->garbageSchedule);

        $contenders = $candidates->filter(fn (WidgetCandidateData $candidate) => $candidate->shown && ! $candidate->kind->isPinned())->values();

        return collect(WidgetKind::cases())
            ->map(fn (WidgetKind $kind) => $candidates->has($kind->value)
                ? $this->candidateVerdict($candidates[$kind->value], $contenders, $candidates)
                : $this->absentVerdict($kind, $context, $replayed))
            ->sort(fn (WidgetVerdict $a, WidgetVerdict $b) => [$a->outcome->isShown() ? 0 : 1, $a->outcome->isShown() ? $a->kind->column() : 0, $a->shortBy ?? PHP_INT_MAX, $a->outcome->order(), $a->kind->column()]
                <=> [$b->outcome->isShown() ? 0 : 1, $b->outcome->isShown() ? $b->kind->column() : 0, $b->shortBy ?? PHP_INT_MAX, $b->outcome->order(), $b->kind->column()])
            ->values()
            ->all();
    }

    /*
     * The lowest total that got a column: the line a candidate had to reach.
     */
    public function cut(FrameData $frame): ?int
    {
        return collect($frame->candidates)
            ->filter(fn (WidgetCandidateData $candidate) => $candidate->shown && ! $candidate->kind->isPinned())
            ->min(fn (WidgetCandidateData $candidate) => $candidate->total());
    }

    /**
     * @param  Collection<int, WidgetCandidateData>  $contenders  the shown candidates that are not pinned, highest total first
     * @param  Collection<string, WidgetCandidateData>  $candidates
     */
    protected function candidateVerdict(WidgetCandidateData $candidate, Collection $contenders, Collection $candidates): WidgetVerdict
    {
        if ($candidate->kind->isPinned()) {
            return new WidgetVerdict($candidate->kind, WidgetOutcome::Pinned, $candidate->kind === WidgetKind::Weather
                ? 'Always takes the first column.'
                : 'Takes the last column while the battery is low.', $candidate->widget, $candidate);
        }

        if ($candidate->shown) {
            return new WidgetVerdict($candidate->kind, WidgetOutcome::Won, $this->wonReason($candidate, $contenders, $candidates), $candidate->widget, $candidate);
        }

        $weakest = $contenders->last();

        if ($weakest === null) {
            return new WidgetVerdict($candidate->kind, WidgetOutcome::ScoreTooLow, 'The pinned widgets took every column.', $candidate->widget, $candidate, 0);
        }

        return new WidgetVerdict(
            $candidate->kind,
            WidgetOutcome::ScoreTooLow,
            $this->lostReason($candidate, $weakest, $contenders),
            $candidate->widget,
            $candidate,
            $weakest->total() - $candidate->total(),
        );
    }

    /**
     * @param  Collection<int, WidgetCandidateData>  $contenders
     * @param  Collection<string, WidgetCandidateData>  $candidates
     */
    protected function wonReason(WidgetCandidateData $candidate, Collection $contenders, Collection $candidates): string
    {
        $place = $contenders->search(fn (WidgetCandidateData $contender) => $contender->kind === $candidate->kind) + 1;

        $reason = $candidate->bonus > 0
            ? "Scored {$candidate->score}, plus {$candidate->bonus} because the previous frame showed it: {$candidate->total()}. Place {$place} of {$contenders->count()}."
            : "Scored {$candidate->score}. Place {$place} of {$contenders->count()}.";

        if ($candidate->bonus === 0) {
            return $reason;
        }

        $beaten = $candidates
            ->reject(fn (WidgetCandidateData $other) => $other->shown)
            ->filter(fn (WidgetCandidateData $other) => $other->total() > $candidate->score)
            ->first();

        return $beaten === null
            ? $reason
            : "{$reason} Without the bonus {$beaten->widget->title} ({$beaten->total()}) would have taken its place.";
    }

    /** @param Collection<int, WidgetCandidateData> $contenders */
    protected function lostReason(WidgetCandidateData $candidate, WidgetCandidateData $weakest, Collection $contenders): string
    {
        $total = $candidate->total();
        $own = $candidate->bonus > 0 ? ", even with its {$candidate->bonus} point bonus for being on the previous frame" : '';

        if ($total === $weakest->total()) {
            return $weakest->bonus > $candidate->bonus
                ? "Tied with {$weakest->widget->title} at {$total}{$own}. {$weakest->widget->title} was on the previous frame, so it stays."
                : "Tied with {$weakest->widget->title} at {$total}{$own}. {$weakest->widget->title} comes first in the column order, so it wins the tie.";
        }

        $keeper = $contenders
            ->filter(fn (WidgetCandidateData $contender) => $contender->bonus > 0 && $total > $contender->score)
            ->last();

        if ($keeper !== null) {
            return "Scored {$total}{$own}, more than {$keeper->widget->title} ({$keeper->score}). But {$keeper->widget->title} was on the previous frame and keeps its place with the stability bonus: {$keeper->score} + {$keeper->bonus} = {$keeper->total()}.";
        }

        $points = $weakest->total() - $total;

        return "{$points} ".($points === 1 ? 'point' : 'points')." short of {$weakest->widget->title} ({$weakest->total()}), the lowest widget in the band{$own}.";
    }

    protected function absentVerdict(WidgetKind $kind, WidgetContext $context, bool $replayed): WidgetVerdict
    {
        [$outcome, $reason] = $this->absence($kind, $context, $replayed);

        return new WidgetVerdict($kind, $outcome, $reason, new WidgetData(icon: $this->icon($kind), title: $this->title($kind), layout: WidgetLayout::Text));
    }

    /** @return array{WidgetOutcome, string} */
    protected function absence(WidgetKind $kind, WidgetContext $context, bool $replayed): array
    {
        $needsWeather = in_array($kind, [WidgetKind::Warning, WidgetKind::Rain, WidgetKind::Wind, WidgetKind::UvIndex, WidgetKind::AirQuality, WidgetKind::Pollen], true);

        if ($needsWeather && $context->weather === null) {
            return $this->missingSource('weather', $replayed);
        }

        return match ($kind) {
            WidgetKind::Warning => $this->warning($context),
            WidgetKind::Rain => $this->rain($context),
            WidgetKind::Wind => $this->wind($context),
            WidgetKind::Garbage => $this->garbage($context, $replayed),
            WidgetKind::Tomorrow => $this->tomorrow($context, $replayed),
            WidgetKind::UvIndex => $this->uvIndex($context),
            WidgetKind::Birthday => [WidgetOutcome::NothingToReport, 'Nobody in the list has a birthday today.'],
            WidgetKind::Groceries => $this->groceries($context, $replayed),
            WidgetKind::Tonight => [WidgetOutcome::NotConnected, 'Not connected to any source yet.'],
            WidgetKind::AirQuality => $this->airQuality($context),
            WidgetKind::Pollen => $this->pollen($context),
            WidgetKind::Battery => $replayed
                ? [WidgetOutcome::NothingToReport, 'The battery was not low. It shows below '.config('frame.battery.widget_below_mv').' mV.']
                : [WidgetOutcome::SourceMissing, 'Only a device frame knows the battery voltage.'],
            default => [WidgetOutcome::NoData, 'Its provider had nothing for this moment.'],
        };
    }

    /** @return array{WidgetOutcome, string} */
    protected function missingSource(string $source, bool $replayed): array
    {
        return [WidgetOutcome::SourceMissing, $replayed
            ? "The device frame had no {$source}: the source failed or its answer was too old."
            : "Built frames have no {$source}: this page never asks Home Assistant."];
    }

    /** @return array{WidgetOutcome, string} */
    protected function warning(WidgetContext $context): array
    {
        if ($context->weather->warnings === null) {
            return [WidgetOutcome::NoData, 'The weather had no warnings of the KMI.'];
        }

        $later = collect($context->weather->warnings)
            ->filter(fn (WeatherWarning $warning) => $warning->from->greaterThan($context->moment->addDay()))
            ->sortBy(fn (WeatherWarning $warning) => $warning->from->getTimestamp())
            ->first();

        return [WidgetOutcome::NothingToReport, $later === null
            ? 'No KMI warning now or in the next 24 hours.'
            : "No KMI warning in the next 24 hours. The next one starts {$later->from->setTimezone($context->moment->timezone)->format('D j M H:i')}."];
    }

    /** @return array{WidgetOutcome, string} */
    protected function rain(WidgetContext $context): array
    {
        $rain = $context->weather->rain;
        $until = $context->moment->addHours(2);

        if ($rain === null) {
            return [WidgetOutcome::NoData, 'The weather had no rain radar.'];
        }

        if (! $rain->covers($context->moment, $until)) {
            return [WidgetOutcome::NoData, 'The rain radar did not cover the next 2 hours.'];
        }

        $peak = collect($rain->between($context->moment, $until))->max(fn (RainStep $step) => $step->intensity) ?? 0;

        if ($peak <= 0) {
            return [WidgetOutcome::NothingToReport, 'Dry on the radar for the next 2 hours.'];
        }

        return [WidgetOutcome::BelowThreshold, 'At most '.$this->number($peak).' mm per hour in the next 2 hours. It shows from '.$this->number((float) config('frame.widgets.rain.minimum_mm_per_hour')).' mm.'];
    }

    /** @return array{WidgetOutcome, string} */
    protected function wind(WidgetContext $context): array
    {
        $speeds = collect($context->weather->hoursBetween($context->moment, $context->moment->addHours(6)))
            ->map(fn (HourForecast $hour) => $hour->windSpeed)
            ->push($context->weather->current?->windSpeed)
            ->filter(fn (?float $speed) => $speed !== null);

        if ($speeds->isEmpty()) {
            return [WidgetOutcome::NoData, 'The weather had no wind speed.'];
        }

        $force = Beaufort::fromKilometresPerHour($speeds->max());

        return [WidgetOutcome::BelowThreshold, "At most {$force} Bft now and in the next 6 hours. It shows from ".config('frame.widgets.wind.from_beaufort').' Bft.'];
    }

    /** @return array{WidgetOutcome, string} */
    protected function garbage(WidgetContext $context, bool $replayed): array
    {
        if ($context->garbage === null) {
            return $this->missingSource('garbage collections', $replayed);
        }

        $today = $context->moment->format('Y-m-d');

        $days = collect($context->garbage->collections)
            ->reject(fn (GarbageCollection $collection) => $collection->isIgnored())
            ->filter(fn (GarbageCollection $collection) => $collection->date >= $today)
            ->groupBy(fn (GarbageCollection $collection) => $collection->date)
            ->sortKeys();

        if ($days->isEmpty()) {
            return [WidgetOutcome::NothingToReport, 'No collection in the schedule.'];
        }

        $daysBefore = (int) config('frame.garbage.days_before');
        $from = $daysBefore === 1 ? 'the day before' : "{$daysBefore} days before";

        $next = $days->keys()->first(fn (string $date) => $date > $today);

        $upcoming = $next === null
            ? ''
            : ' Next: '.$this->names($days[$next]).' on '.CarbonImmutable::parse($next, $context->moment->timezone)->format('D j M').", it shows from {$from}.";

        if ($days->has($today)) {
            return [WidgetOutcome::OutsideItsTime, 'Collected today ('.$this->names($days[$today]).'): the bins are out, so it no longer shows.'.$upcoming];
        }

        return [WidgetOutcome::OutsideItsTime, ltrim($upcoming)];
    }

    /** @param Collection<int, GarbageCollection> $collections */
    protected function names(Collection $collections): string
    {
        return $collections->map(fn (GarbageCollection $collection) => $collection->name())->unique()->implode(', ');
    }

    /** @return array{WidgetOutcome, string} */
    protected function tomorrow(WidgetContext $context, bool $replayed): array
    {
        $from = (int) config('frame.widgets.tomorrow.from_hour');

        if ($context->moment->hour < $from) {
            return [WidgetOutcome::OutsideItsTime, sprintf('Shows from %02d:00.', $from)];
        }

        if ($context->weather === null) {
            return $this->missingSource('weather', $replayed);
        }

        return [WidgetOutcome::NoData, 'The weather had no forecast for tomorrow.'];
    }

    /** @return array{WidgetOutcome, string} */
    protected function uvIndex(WidgetContext $context): array
    {
        $highest = collect($context->weather->hoursBetween($context->moment, $context->moment->addDay()->startOfDay()))
            ->map(fn (HourForecast $hour) => $hour->uvIndex)
            ->push($context->weather->current?->uvIndex)
            ->filter(fn (?float $index) => $index !== null)
            ->max();

        if ($highest === null) {
            return [WidgetOutcome::NoData, 'The weather had no UV index.'];
        }

        return [WidgetOutcome::BelowThreshold, 'UV index at most '.(int) round($highest).' for the rest of today. It shows from '.config('frame.widgets.uv_index.from_index').'.'];
    }

    /** @return array{WidgetOutcome, string} */
    protected function groceries(WidgetContext $context, bool $replayed): array
    {
        if ($context->groceries === null) {
            return $this->missingSource('shopping list', $replayed);
        }

        $count = count($context->groceries->items);
        $minimum = (int) config('frame.groceries.minimum');
        $maximum = (int) config('frame.groceries.maximum');

        if ($count === 0) {
            return [WidgetOutcome::NothingToReport, 'The shopping list was empty.'];
        }

        if ($count < $minimum) {
            return [WidgetOutcome::BelowThreshold, "{$count} open items. It shows from {$minimum}."];
        }

        return [WidgetOutcome::BelowThreshold, "{$count} open items, more than {$maximum}. A long list means the shopping trip is already planned."];
    }

    /** @return array{WidgetOutcome, string} */
    protected function airQuality(WidgetContext $context): array
    {
        $index = $context->weather->airQualityIndex;

        if ($index === null) {
            return [WidgetOutcome::NoData, 'The weather had no air quality index.'];
        }

        return [WidgetOutcome::BelowThreshold, "Air quality index {$index}. It shows from ".config('frame.widgets.air_quality.from_index').'.'];
    }

    /** @return array{WidgetOutcome, string} */
    protected function pollen(WidgetContext $context): array
    {
        $levels = PollenLevel::cases();

        $readings = collect($context->weather->pollen ?? [])->filter(fn (PollenReading $reading) => $reading->level !== null);

        if ($context->weather->pollen === null) {
            return [WidgetOutcome::NoData, 'The weather had no pollen readings.'];
        }

        if ($readings->isEmpty()) {
            return [WidgetOutcome::NothingToReport, 'No pollen of the watched plants in the air.'];
        }

        $highest = $readings->sortByDesc(fn (PollenReading $reading) => array_search($reading->level, $levels, true))->first();

        return [WidgetOutcome::BelowThreshold, ucfirst($highest->plant->value)." at most {$highest->level->value}. It shows from ".config('frame.widgets.pollen.from_level').'.'];
    }

    protected function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    protected function title(WidgetKind $kind): string
    {
        return match ($kind) {
            WidgetKind::Weather => 'Weer',
            WidgetKind::Warning => 'Opgelet',
            WidgetKind::Rain => 'Regen',
            WidgetKind::Wind => 'Wind',
            WidgetKind::Garbage => 'Afval',
            WidgetKind::Tomorrow => 'Morgen',
            WidgetKind::UvIndex => 'Zonkracht',
            WidgetKind::Birthday => 'Jarig',
            WidgetKind::Groceries => 'Boodschappen',
            WidgetKind::Tonight => 'Vanavond',
            WidgetKind::AirQuality => 'Lucht',
            WidgetKind::Pollen => 'Pollen',
            WidgetKind::Sun => 'Zon',
            WidgetKind::Moon => 'Maan',
            WidgetKind::Daylight => 'Daglicht',
            WidgetKind::Battery => 'Batterij',
        };
    }

    protected function icon(WidgetKind $kind): string
    {
        return match ($kind) {
            WidgetKind::Weather, WidgetKind::Tomorrow => 'weather-cloudy',
            WidgetKind::Warning => 'warning',
            WidgetKind::Rain => 'umbrella',
            WidgetKind::Wind => 'wind',
            WidgetKind::Garbage => 'trash',
            WidgetKind::UvIndex => 'sunglasses',
            WidgetKind::Birthday => 'cake',
            WidgetKind::Groceries => 'cart',
            WidgetKind::Tonight => 'cutlery',
            WidgetKind::AirQuality => 'air',
            WidgetKind::Pollen => 'pollen',
            WidgetKind::Sun => 'sunrise',
            WidgetKind::Moon => 'moon',
            WidgetKind::Daylight => 'daylight',
            WidgetKind::Battery => 'battery',
        };
    }
}
