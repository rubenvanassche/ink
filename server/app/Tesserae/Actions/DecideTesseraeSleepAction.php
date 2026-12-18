<?php

namespace App\Tesserae\Actions;

use App\Device\SlotSchedule;
use App\Models\TesseraeDevice;
use App\Tesserae\Enums\FrameAnswer;
use Carbon\CarbonImmutable;

/*
 * The `next_poll_s` of a status post. The firmware posts its status after the frame request of
 * the same wake, so the frame answer decides. The firmware accepts 30 seconds to 7 days and
 * sleeps 60 seconds on anything else; every value here stays between 60 seconds and 24 hours.
 */
class DecideTesseraeSleepAction
{
    public function __construct(protected SlotSchedule $schedule) {}

    public function execute(TesseraeDevice $device, CarbonImmutable $moment): int
    {
        return match ($this->frameAnswerOfThisWake($device, $moment)) {
            FrameAnswer::Rendering => 60,
            FrameAnswer::Failed => 60 * 60,
            FrameAnswer::ButtonFrame => $this->schedule->sleepSeconds($moment, afterButtonPress: true),
            default => $this->schedule->sleepSeconds($moment),
        };
    }

    /*
     * An answer older than three minutes belongs to an earlier wake whose status post never
     * arrived.
     */
    protected function frameAnswerOfThisWake(TesseraeDevice $device, CarbonImmutable $moment): ?FrameAnswer
    {
        if ($device->frame_answered_at === null) {
            return null;
        }

        if ($device->frame_answered_at->diffInSeconds($moment, true) > 3 * 60) {
            return null;
        }

        return $device->frame_answer;
    }
}
