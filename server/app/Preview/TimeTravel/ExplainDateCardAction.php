<?php

namespace App\Preview\TimeTravel;

use App\Frame\Actions\ChooseDateCardAction;
use App\Frame\DateCards\Decoration;
use App\Models\DateCard;

/*
 * Where the date card of a time travel frame comes from, in one sentence.
 */
class ExplainDateCardAction
{
    public function __construct(protected ChooseDateCardAction $chooseDateCard) {}

    public function execute(TimeTravelFrame $frame): string
    {
        $decoration = Decoration::tryFrom($frame->frame->dateCard->decoration ?? '');

        $card = $decoration === null ? 'An ordinary day.' : "{$decoration->title()}.";

        if ($frame->isReplayed()) {
            return "{$card} The card the device frame showed.";
        }

        if (DateCard::forDay($frame->moment) !== null) {
            return "{$card} The card a device frame stored for this day.";
        }

        $choice = $this->chooseDateCard->execute($frame->moment);

        return $choice->winner() === null
            ? "{$card} No date card rule applies on this day."
            : "{$card} Rule {$choice->ruleName()}, priority {$choice->priority()}, chosen without weather.";
    }
}
