<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;

/*
 * Boodschappen: a short list holds what the shop did not have, a long one means the trip is
 * planned, so the score falls from 65 at `groceries.minimum` to 40 at `groceries.maximum`. Up
 * to three items show by name, more as a count.
 */
class GroceriesWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        if ($context->groceries === null) {
            return NoWidget::missing('shopping list');
        }

        $items = $context->groceries->items;
        $count = count($items);
        $minimum = config('frame.groceries.minimum');
        $maximum = config('frame.groceries.maximum');

        if ($count === 0) {
            return new NoWidget(WidgetOutcome::NothingToReport, 'The shopping list was empty.');
        }

        if ($count < $minimum) {
            return new NoWidget(WidgetOutcome::BelowThreshold, "{$count} open items. It shows from {$minimum}.");
        }

        if ($count > $maximum) {
            return new NoWidget(WidgetOutcome::BelowThreshold, "{$count} open items, more than {$maximum}. A long list means the shopping trip is already planned.");
        }

        $widget = $count <= 3
            ? new WidgetData(icon: 'cart', title: 'Boodschappen', layout: WidgetLayout::Lines, lines: $items)
            : new WidgetData(icon: 'cart', title: 'Boodschappen', layout: WidgetLayout::Value, value: (string) $count, sub: 'op de lijst');

        $score = $maximum === $minimum ? 65 : (int) round(65 - 25 * ($count - $minimum) / ($maximum - $minimum));

        return new WidgetCandidateData(WidgetKind::Groceries, $score, $widget);
    }
}
