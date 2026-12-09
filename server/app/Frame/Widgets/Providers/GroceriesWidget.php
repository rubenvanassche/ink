<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;

/*
 * Boodschappen: the open items of the shopping list, from `groceries.minimum` (1) up to
 * `groceries.maximum` (15). A short list holds what the shop did not have, which is when the
 * family needs a reminder; a long list means the trip is planned. So the score falls from 65 at
 * the minimum to 40 at the maximum. Up to three items show by name, one per line (the lines
 * the widget has); more show as a count, "12 op de lijst". A long name shrinks (`fitNames` in
 * the frame page) and is cut only below the smallest size.
 */
class GroceriesWidget implements WidgetProvider
{
    protected int $nameLines = 3;

    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $items = $context->groceries?->items ?? [];
        $count = count($items);

        if ($count < config('frame.groceries.minimum')) {
            return null;
        }

        if ($count > config('frame.groceries.maximum')) {
            return null;
        }

        $widget = $count <= $this->nameLines
            ? new WidgetData(icon: 'cart', title: 'Boodschappen', layout: WidgetLayout::Lines, lines: $items)
            : new WidgetData(icon: 'cart', title: 'Boodschappen', layout: WidgetLayout::Value, value: (string) $count, sub: 'op de lijst');

        return new WidgetCandidateData(WidgetKind::Groceries, $this->score($count), $widget);
    }

    protected function score(int $count): int
    {
        $minimum = config('frame.groceries.minimum');
        $maximum = config('frame.groceries.maximum');

        if ($maximum === $minimum) {
            return 65;
        }

        return (int) round(65 - 25 * ($count - $minimum) / ($maximum - $minimum));
    }
}
