<?php

namespace App\Frame\Widgets;

use App\Frame\Data\WidgetCandidateData;

/*
 * One widget: nothing when it has nothing to say, or a score from 0 to 100 with what to show.
 * Urgent is 80 to 100, relevant 40 to 79, filler below 40.
 */
interface WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData;
}
