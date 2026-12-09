<?php

namespace App\Preview\TimeTravel;

use App\Frame\Data\FrameData;
use App\Frame\Rendering\RenderedFrame;
use Carbon\CarbonImmutable;

/*
 * The frame of one moment of the time travel page: the snapshot of the device frame it replays,
 * or the frame built from the stored data when no device frame covers the moment.
 */
class TimeTravelFrame
{
    public function __construct(
        public CarbonImmutable $moment,
        public FrameData $frame,
        public ?RenderedFrame $replayed,
    ) {}

    public function isReplayed(): bool
    {
        return $this->replayed !== null;
    }

    /*
     * Where the page renders it, one folder per moment, reused while the data stays the same.
     */
    public function renderFolder(): RenderedFrame
    {
        $time = $this->moment->second === 0 ? $this->moment->format('Hi') : $this->moment->format('His');

        return new RenderedFrame("time-travel/{$this->moment->format('Y-m-d')}/{$time}");
    }
}
