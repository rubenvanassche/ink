<?php

namespace App\Frame\Widgets;

use App\Frame\Data\WidgetCandidateData;

/*
 * One widget: a score from 0 to 100 with what to show, or why it has nothing. Urgent is 80 to
 * 100, relevant 40 to 79, filler below 40.
 */
interface WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget;
}
