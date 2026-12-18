<?php

namespace App\Device\Actions;

use App\Frame\Actions\GatherFrameDataAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderedFrame;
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
     * then finds the frame ready. A failed render leaves no folder, so the panel keeps the
     * frame it shows, and the status page shows the failure until a render succeeds.
     */
    public function execute(CarbonImmutable $moment, bool $buttonPress = false, bool $fresh = false): RenderedFrame
    {
        $target = $buttonPress
            ? RenderedFrame::forButtonPress($moment)
            : RenderedFrame::forDeviceSlot($moment);

        return Cache::lock("render:{$target->directory}", 300)->block(120, function () use ($target, $moment, $buttonPress, $fresh) {
            if (! $fresh && $target->has('frame.bin')) {
                return $target;
            }

            try {
                $rendered = $this->renderFrame->execute($this->gatherFrameData->execute($moment, $buttonPress, forDevice: true), $target, fresh: true);
            } catch (Throwable $exception) {
                $this->removeFailedRender($target);

                Cache::forever('render:failure', [
                    'frame' => $target->directory,
                    'message' => $exception->getMessage(),
                    'at' => now()->toIso8601String(),
                ]);

                throw $exception;
            }

            Cache::forget('render:failure');

            return $rendered;
        });
    }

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
