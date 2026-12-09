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
        {--next : Render the next slot however far away it is}
        {--fresh : Render again even when the frame exists}';

    protected $description = 'Render the device frame of the next slot when it starts within 5 minutes, so the device gets it at once';

    public function handle(SlotSchedule $schedule, RenderDeviceFrameAction $renderDeviceFrame): int
    {
        $now = CarbonImmutable::now($schedule->timezone);
        $slot = $schedule->nextSlotAfter($now);

        if (! $this->option('next') && $now->diffInSeconds($slot) > 5 * 60) {
            $this->comment("The next slot {$slot->format('Y-m-d H:i')} is more than 5 minutes away, nothing to render.");

            return self::SUCCESS;
        }

        $existing = RenderedFrame::forDeviceSlot($slot);

        if (! $this->option('fresh') && $existing->has(RenderOutput::Frame->value)) {
            $this->comment("The frame for slot {$slot->format('Y-m-d H:i')} is already in {$existing->directory}.");

            return self::SUCCESS;
        }

        $this->info("Rendering the frame for slot {$slot->format('Y-m-d H:i')}...");

        try {
            $rendered = $renderDeviceFrame->execute($slot, fresh: (bool) $this->option('fresh'));
        } catch (Throwable $exception) {
            report($exception);

            $this->error("Rendering failed: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->comment("Frame ready in {$rendered->directory}.");

        return self::SUCCESS;
    }
}
