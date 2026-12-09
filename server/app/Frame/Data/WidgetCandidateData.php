<?php

namespace App\Frame\Data;

use App\Frame\Widgets\WidgetKind;
use Spatie\LaravelData\Data;

/*
 * A widget that wants a place in the band. ChooseBandAction adds the stability bonus and marks
 * the ones that got a column; a frame keeps all candidates in its snapshot, so the next frame
 * knows which widgets were shown and the preview can show every score.
 */
class WidgetCandidateData extends Data
{
    public function __construct(
        public WidgetKind $kind,
        public int $score,
        public WidgetData $widget,
        public int $bonus = 0,
        public bool $shown = false,
    ) {}

    public function total(): int
    {
        return $this->score + $this->bonus;
    }
}
