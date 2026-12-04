<?php

namespace App\Device\Actions;

use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class RenderDeviceFrameAction
{
    public function __construct(
        protected ChooseFakeFrameContentAction $chooseContent,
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

            $content = $this->chooseContent->execute($moment, $buttonPress);

            return $this->renderFrame->execute(
                $content->scenario,
                photo: $content->photo,
                fresh: true,
                outputs: [RenderOutput::Frame, RenderOutput::InkAdapted],
                updatedAt: $moment->setTimezone(config('frame.schedule.timezone')),
                into: $target,
            );
        });
    }
}
