<?php

namespace App\Preview\TimeTravel;

use App\Frame\Actions\GatherFrameDataAction;
use Carbon\CarbonImmutable;

/*
 * The frame for any moment (docs/ARCHITECTURE.md section 11): the snapshot of the device frame
 * the panel showed then, or else the frame built from the stored events, without weather,
 * shopping list and garbage, and with the fake photo. It never asks Home Assistant.
 */
class GatherTimeTravelFrameAction
{
    public function __construct(
        protected TimeTravelTimeline $timeline,
        protected GatherFrameDataAction $gatherFrameData,
    ) {}

    public function execute(CarbonImmutable $moment): TimeTravelFrame
    {
        $replayed = $this->timeline->replayedAt($moment);

        return new TimeTravelFrame($moment, $replayed?->snapshot() ?? $this->gatherFrameData->execute($moment), $replayed);
    }
}
