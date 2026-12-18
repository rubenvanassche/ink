<?php

namespace App\Frame\Widgets\Providers;

use App\Calendar\Actions\GatherBirthdaysAction;
use App\Calendar\Birthday;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;

class BirthdayWidget implements WidgetProvider
{
    public function __construct(protected GatherBirthdaysAction $gatherBirthdays) {}

    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        $names = $this->gatherBirthdays
            ->execute()
            ->filter(fn (Birthday $birthday) => $birthday->fallsOn($context->moment))
            ->map(fn (Birthday $birthday) => $birthday->name);

        if ($names->isEmpty()) {
            return new NoWidget(WidgetOutcome::NothingToReport, 'Nobody in the list has a birthday today.');
        }

        return new WidgetCandidateData(WidgetKind::Birthday, 70, new WidgetData(
            icon: 'cake',
            title: 'Jarig',
            layout: WidgetLayout::Text,
            value: $names->implode(', '),
        ));
    }
}
