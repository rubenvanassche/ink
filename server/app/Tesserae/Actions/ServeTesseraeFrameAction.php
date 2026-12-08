<?php

namespace App\Tesserae\Actions;

use App\Device\Actions\ReadDeviceFrameAction;
use App\Device\Actions\RenderDeviceFrameAction;
use App\Device\EntityTag;
use App\Device\SlotSchedule;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use App\Models\TesseraeDevice;
use App\Tesserae\Enums\FrameAnswer;
use App\Tesserae\TesseraeFrame;
use Carbon\CarbonImmutable;
use Throwable;

use function Illuminate\Support\defer;

/*
 * The frame request of the Tesserae firmware gives up after 10 seconds and a render takes 5
 * to 40, so a frame that does not exist yet is never rendered inside the request. The answer
 * is a 204, the render runs after it, and the status post of the same wake asks the device to
 * come back in a minute.
 */
class ServeTesseraeFrameAction
{
    public function __construct(
        protected SlotSchedule $schedule,
        protected RenderDeviceFrameAction $renderDeviceFrame,
        protected ReadDeviceFrameAction $readDeviceFrame,
        protected TranslateFrameToTesseraeAction $translateFrame,
    ) {}

    public function execute(TesseraeDevice $device, CarbonImmutable $moment, ?string $ifNoneMatch = null, ?string $button = null, ?int $buttonEventId = null): TesseraeFrame
    {
        if ($button !== null) {
            $this->rememberButtonPress($device, $moment, $buttonEventId);
        }

        $buttonFrame = $this->buttonFrame($device, $moment);
        $slot = $buttonFrame === null ? $this->schedule->slotForRequest($moment) : null;
        $target = $buttonFrame ?? RenderedFrame::forDeviceSlot($slot);

        $served = $this->serve($device, $target, $slot, $ifNoneMatch);

        $device->update([
            'frame_answer' => $served->answer,
            'frame_answered_at' => $moment->utc(),
            'failed_frame' => $served->answer === FrameAnswer::Failed ? $target->directory : null,
        ]);

        return $served;
    }

    /*
     * The firmware repeats the event id when it retries the same request. Id 0 means the
     * counter started again, so it is always a new press.
     */
    protected function rememberButtonPress(TesseraeDevice $device, CarbonImmutable $moment, ?int $eventId): void
    {
        if ($eventId !== null && $eventId !== 0 && $eventId === $device->last_button_event_id && $device->button_frame !== null) {
            return;
        }

        $device->update([
            'button_frame' => RenderedFrame::forButtonPress($moment)->directory,
            'button_pressed_at' => $moment->utc(),
            'last_button_event_id' => $eventId,
        ]);
    }

    /*
     * The frame of a button press stays on the panel until the wake the press asked for: the
     * next slot, or the one after when the next is less than 15 minutes away. A wake in
     * between (the one that collects the frame after its render) gets the same frame.
     */
    protected function buttonFrame(TesseraeDevice $device, CarbonImmutable $moment): ?RenderedFrame
    {
        if ($device->button_frame === null || $device->button_pressed_at === null) {
            return null;
        }

        $pressedAt = $device->button_pressed_at;
        $nextWake = $pressedAt->addSeconds($this->schedule->sleepSeconds($pressedAt, afterButtonPress: true));

        if ($moment->lessThan($pressedAt)) {
            return null;
        }

        if ($moment->greaterThanOrEqualTo($nextWake->subMinutes(5))) {
            return null;
        }

        return new RenderedFrame($device->button_frame);
    }

    protected function serve(TesseraeDevice $device, RenderedFrame $target, ?CarbonImmutable $slot, ?string $ifNoneMatch): TesseraeFrame
    {
        $answer = $slot === null ? FrameAnswer::ButtonFrame : FrameAnswer::SlotFrame;

        if (! $target->has(RenderOutput::Frame->value)) {
            if ($device->failed_frame === $target->directory) {
                return new TesseraeFrame(503, FrameAnswer::Failed, $target, $slot);
            }

            $this->renderAfterAnswer($device, $slot ?? $device->button_pressed_at, buttonPress: $slot === null);

            return new TesseraeFrame(204, FrameAnswer::Rendering, $target, $slot, renderedOnRequest: true);
        }

        try {
            $bytes = $this->translateFrame->execute($this->readDeviceFrame->execute($target));
        } catch (Throwable $exception) {
            report($exception);

            return new TesseraeFrame(503, FrameAnswer::Failed, $target, $slot);
        }

        $renderId = substr(hash('sha256', $bytes), 0, 16);

        return new TesseraeFrame(
            status: EntityTag::matches($ifNoneMatch, $renderId) ? 304 : 200,
            answer: $answer,
            frame: $target,
            slot: $slot,
            renderId: $renderId,
        );
    }

    /*
     * A failed render is remembered on the device: its next frame request gets a 503 and one
     * hour of sleep, as in our own contract, instead of a render attempt every minute.
     */
    protected function renderAfterAnswer(TesseraeDevice $device, CarbonImmutable $moment, bool $buttonPress): void
    {
        defer(function () use ($device, $moment, $buttonPress) {
            set_time_limit(0);

            try {
                $this->renderDeviceFrame->execute($moment, $buttonPress);
            } catch (Throwable $exception) {
                report($exception);

                $target = $buttonPress ? RenderedFrame::forButtonPress($moment) : RenderedFrame::forDeviceSlot($moment);

                $device->update(['failed_frame' => $target->directory]);
            }
        });
    }
}
