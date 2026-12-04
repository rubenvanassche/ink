<?php

namespace App\Console\Commands;

use App\Device\Actions\RenderDeviceFrameAction;
use App\Device\SlotSchedule;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class RenderDeviceFrameCommand extends Command
{
    protected $signature = 'render-device-frame
        {slot? : `next` for the next slot, or a local time such as "2026-12-04 15:00". Without it, the next slot when it starts within 5 minutes}
        {--fresh : Render again even when the frame exists}';

    protected $description = 'Render the device frame of a slot ahead of time, so the endpoint serves it at once';

    public function handle(SlotSchedule $schedule, RenderDeviceFrameAction $renderDeviceFrame): int
    {
        $now = CarbonImmutable::now($schedule->timezone);

        $slot = $this->slot($schedule, $now);

        if ($slot === null) {
            return self::FAILURE;
        }

        if ($this->argument('slot') === null && $now->diffInSeconds($slot) > 5 * 60) {
            $this->comment("The next slot {$slot->format('Y-m-d H:i')} is more than 5 minutes away, nothing to render.");

            return self::SUCCESS;
        }

        $existing = RenderedFrame::forDeviceSlot($slot);

        if (! $this->option('fresh') && $existing->has(RenderOutput::Frame->value)) {
            $this->comment("The frame for slot {$slot->format('Y-m-d H:i')} is already in {$existing->directory}.");

            return self::SUCCESS;
        }

        $this->info("Rendering the frame for slot {$slot->format('Y-m-d H:i')}...");

        $started = microtime(true);

        try {
            $rendered = $renderDeviceFrame->execute($slot, fresh: (bool) $this->option('fresh'));
        } catch (Throwable $exception) {
            report($exception);

            $this->error("Rendering failed: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $seconds = round(microtime(true) - $started, 1);
        $details = $rendered->details();

        $this->comment("Frame ready in {$rendered->directory} ({$details['scenario']}, {$details['photo']}) after {$seconds} s.");

        return self::SUCCESS;
    }

    protected function slot(SlotSchedule $schedule, CarbonImmutable $now): ?CarbonImmutable
    {
        $argument = $this->argument('slot');

        if ($argument === null || $argument === 'next') {
            return $schedule->nextSlotAfter($now);
        }

        try {
            $slot = CarbonImmutable::parse($argument, $schedule->timezone);
        } catch (Throwable) {
            $this->error("`{$argument}` is not a time.");

            return null;
        }

        $isSlot = $schedule->slotsOn($slot)->contains(fn (CarbonImmutable $candidate) => $candidate->equalTo($slot));

        if (! $isSlot) {
            $this->error("{$slot->format('Y-m-d H:i')} is not a slot of the schedule.");

            return null;
        }

        return $slot;
    }
}
