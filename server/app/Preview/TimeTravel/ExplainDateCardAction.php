<?php

namespace App\Preview\TimeTravel;

use App\Models\DateCard;

/*
 * Where the date card of a time travel frame comes from, in one sentence.
 */
class ExplainDateCardAction
{
    public function execute(TimeTravelFrame $frame): string
    {
        $decoration = $frame->frame->dateCard->decoration;

        $card = $decoration === null ? 'An ordinary day.' : "Card {$decoration}.";

        if ($frame->isReplayed()) {
            return "{$card} The card the device frame showed.";
        }

        if (DateCard::forDay($frame->moment) !== null) {
            return "{$card} The card a device frame stored for this day.";
        }

        return $decoration === null
            ? "{$card} No date card rule applies on this day."
            : "{$card} The card the rules give without weather.";
    }
}
