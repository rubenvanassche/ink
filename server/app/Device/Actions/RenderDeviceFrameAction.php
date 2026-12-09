<?php

namespace App\Device\Actions;

use App\Frame\Actions\GatherFrameDataAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderDeviceFrameAction
{
    public function __construct(
        protected GatherFrameDataAction $gatherFrameData,
        protected RenderFrameAction $renderFrame,
    ) {}

    /*
     * Renders the frame of a slot, or of a button press at that moment. The scheduler and an
     * early device can ask for the same slot at the same time, so one waits for the other and
     * then finds the frame ready.
     */
    public function execute(CarbonImmutable $moment, bool $buttonPress = false, bool $fresh = false): RenderedFrame
    {
        $target = $buttonPress
            ? RenderedFrame::forButtonPress($moment)
            : RenderedFrame::forDeviceSlot($moment);

        return Cache::lock("device-frame:{$target->directory}", 300)->block(120, function () use ($target, $moment, $buttonPress, $fresh) {
            if (! $fresh && $target->has(RenderOutput::Frame->value)) {
                return $target;
            }

            $frame = $this->gatherFrameData->execute($moment, $buttonPress, keepDateCard: true);

            try {
                return $this->renderFrame->execute(
                    $frame->slug,
                    fresh: true,
                    outputs: [RenderOutput::Frame, RenderOutput::InkAdapted],
                    updatedAt: $frame->updatedAt,
                    into: $target,
                    snapshot: $frame,
                );
            } catch (Throwable $exception) {
                $this->removeFailedRender($target);

                throw $exception;
            }
        });
    }

    /*
     * A failed render leaves a folder without a frame. It goes, and so does its day folder
     * when nothing else is in it.
     */
    protected function removeFailedRender(RenderedFrame $target): void
    {
        $disk = Storage::disk('frames');

        $disk->deleteDirectory($target->directory);

        $day = dirname($target->directory);

        if ($disk->allFiles($day) === [] && $disk->allDirectories($day) === []) {
            $disk->deleteDirectory($day);
        }
    }
}
