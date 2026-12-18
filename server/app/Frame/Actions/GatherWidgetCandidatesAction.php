<?php

namespace App\Frame\Actions;

use App\Frame\Data\WidgetCandidateData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;

class GatherWidgetCandidatesAction
{
    /** @return array<int, WidgetCandidateData> */
    public function execute(WidgetContext $context): array
    {
        return collect($this->outcomes($context))
            ->whereInstanceOf(WidgetCandidateData::class)
            ->values()
            ->all();
    }

    /**
     * What every provider answers: its candidate or why it has none.
     *
     * @return array<string, WidgetCandidateData|NoWidget> by kind
     */
    public function outcomes(WidgetContext $context): array
    {
        return collect(WidgetKind::cases())
            ->mapWithKeys(fn (WidgetKind $kind) => [$kind->value => app($kind->provider())->candidate($context)])
            ->all();
    }
}
