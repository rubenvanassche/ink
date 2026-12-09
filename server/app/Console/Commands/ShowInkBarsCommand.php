<?php

namespace App\Console\Commands;

use App\Device\SlotSchedule;
use App\Frame\Actions\PackFrameAction;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMap;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class ShowInkBarsCommand extends Command
{
    protected $signature = 'show-ink-bars';

    protected $description = 'Write six equal bars, one per ink from left to right in the order white, black, red, yellow, blue, green, as the frame of the next slot, so the panel shows them on its next wake';

    public function handle(SlotSchedule $schedule, PackFrameAction $packFrame): int
    {
        $slot = $schedule->nextSlotAfter(CarbonImmutable::now());
        $frame = RenderedFrame::forDeviceSlot($slot);

        $this->info("Writing the ink bars as the frame of slot {$slot->setTimezone($schedule->timezone)->format('Y-m-d H:i')}...");

        $row = collect(Ink::cases())->map(fn (Ink $ink) => str_repeat(chr($ink->index()), 200))->implode('');

        Storage::disk('frames')->deleteDirectory($frame->directory);
        Storage::disk('frames')->put("{$frame->directory}/".RenderOutput::Frame->value, $packFrame->execute(new InkMap(1200, 1600, str_repeat($row, 1600))));

        $this->comment("Done. The device shows the bars from its wake at that slot. Delete frames/{$frame->directory} to go back to the rendered frame.");

        return self::SUCCESS;
    }
}
