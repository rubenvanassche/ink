<?php

namespace App\Calendar\Actions;

use App\Calendar\CalendarEntry;
use App\Calendar\EventRule;
use Illuminate\Support\Collection;

/*
 * Applies `event_rules` from config.yaml to the event titles: the first rule that matches
 * hides the event, gives it a short name or turns it into an icon in the day cell.
 */
class ApplyEventRulesAction
{
    /**
     * @param  Collection<int, CalendarEntry>  $entries
     * @return Collection<int, CalendarEntry>
     */
    public function execute(Collection $entries): Collection
    {
        $rules = collect(config('frame.event_rules'))->map(fn (array $rule) => EventRule::fromConfig($rule));

        return $entries
            ->map(function (CalendarEntry $entry) use ($rules) {
                $rule = $rules->first(fn (EventRule $rule) => $rule->matches($entry));

                if ($rule === null) {
                    return $entry;
                }

                if ($rule->hide) {
                    return null;
                }

                return $entry->with(title: $rule->name, icon: $rule->icon);
            })
            ->filter()
            ->values();
    }
}
