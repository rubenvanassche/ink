<?php

namespace App\Frame\Widgets\Providers;

use App\Calendar\Actions\GatherBirthdaysAction;
use App\Calendar\Birthday;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;

/*
 * Jarig: everyone of the birthdays (config.yaml and the contacts) who has a birthday today.
 * Relevant, 70.
 */
class BirthdayWidget implements WidgetProvider
{
    public function __construct(protected GatherBirthdaysAction $gatherBirthdays) {}

    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $names = $this->gatherBirthdays
            ->execute()
            ->filter(fn (Birthday $birthday) => $birthday->fallsOn($context->moment))
            ->map(fn (Birthday $birthday) => $birthday->name);

        if ($names->isEmpty()) {
            return null;
        }

        return new WidgetCandidateData(WidgetKind::Birthday, 70, new WidgetData(
            icon: 'cake',
            title: 'Jarig',
            layout: WidgetLayout::Text,
            value: $names->implode(', '),
        ));
    }
}
