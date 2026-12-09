<?php

namespace App\Tesserae\Actions;

use App\Device\Actions\RenderDeviceFrameAction;
use App\Device\SlotSchedule;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use App\Tesserae\Enums\FrameAnswer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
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
        protected ReadTesseraeFrameAction $readFrame,
    ) {}

    public function execute(TesseraeDevice $device, Request $request, CarbonImmutable $moment): Response
    {
        if (is_string($request->query('button'))) {
            $this->rememberButtonPress($device, $moment, $this->eventId($request));
        }

        $buttonFrame = $this->buttonFrame($device, $moment);
        $slot = $buttonFrame === null ? $this->schedule->slotForRequest($moment) : null;
        $frame = $buttonFrame ?? RenderedFrame::forDeviceSlot($slot);

        [$answer, $response] = $this->answer($device, $frame, $slot, $request);

        $device->update([
            'frame_answer' => $answer,
            'frame_answered_at' => $moment->utc(),
            'failed_frame' => $answer === FrameAnswer::Failed ? $frame->directory : null,
        ]);

        DeviceRequest::record('frame', $device->device_id, $response->getStatusCode(), [
            'firmware' => $device->firmware,
            'frame' => $frame->directory,
        ]);

        return $response;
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

    protected function eventId(Request $request): ?int
    {
        $eventId = filter_var($request->query('button_event_id') ?? $request->query('event'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $eventId === false ? null : $eventId;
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

    /** @return array{FrameAnswer, Response} */
    protected function answer(TesseraeDevice $device, RenderedFrame $frame, ?CarbonImmutable $slot, Request $request): array
    {
        if (! $frame->has(RenderOutput::Frame->value)) {
            if ($device->failed_frame === $frame->directory) {
                return [FrameAnswer::Failed, response('', 503)];
            }

            $this->renderAfterAnswer($device, $slot ?? $device->button_pressed_at, buttonPress: $slot === null);

            return [FrameAnswer::Rendering, response('', 204)];
        }

        try {
            $bytes = $this->readFrame->execute($frame);
        } catch (Throwable $exception) {
            report($exception);

            return [FrameAnswer::Failed, response('', 503)];
        }

        $renderId = substr(hash('sha256', $bytes), 0, 16);

        $url = route('tesserae.renders.show', [
            'deviceId' => $device->device_id,
            'renderId' => $renderId,
            'frame' => $frame->directory,
        ]);

        $response = response()->json([
            'url' => $url,
            'format' => 'bin',
            'panel_w' => 1200,
            'panel_h' => 1600,
            'render_id' => $renderId,
            'renderer_id' => "familieframe__{$device->device_id}",
            'button_wake_s' => 0,
        ], 200, [
            'Content-Location' => $url,
            'Cache-Control' => 'no-cache',
        ])->setEtag($renderId);

        $response->isNotModified($request);

        return [$slot === null ? FrameAnswer::ButtonFrame : FrameAnswer::SlotFrame, $response];
    }

    /*
     * A failed render is remembered on the device: its next frame request gets a 503 and one
     * hour of sleep, instead of a render attempt every minute.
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
