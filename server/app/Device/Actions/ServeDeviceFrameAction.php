<?php

namespace App\Device\Actions;

use App\Device\DeviceRequestHeaders;
use App\Device\ServedFrame;
use App\Device\SlotSchedule;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use App\Models\DeviceRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ServeDeviceFrameAction
{
    public function __construct(
        protected SlotSchedule $schedule,
        protected RenderDeviceFrameAction $renderDeviceFrame,
    ) {}

    public function execute(DeviceRequestHeaders $headers, CarbonImmutable $moment): ServedFrame
    {
        $served = $this->serve($headers, $moment);

        try {
            $this->log($headers, $moment, $served);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $served;
    }

    protected function serve(DeviceRequestHeaders $headers, CarbonImmutable $moment): ServedFrame
    {
        $slot = $headers->isButtonPress() ? null : $this->schedule->slotForRequest($moment);

        $target = $slot === null
            ? RenderedFrame::forButtonPress($moment)
            : RenderedFrame::forDeviceSlot($slot);

        $renderedOnRequest = ! $target->has(RenderOutput::Frame->value);

        try {
            $frame = $this->renderDeviceFrame->execute($slot ?? $moment, $headers->isButtonPress());

            $bytes = $this->bytes($frame);
        } catch (Throwable $exception) {
            report($exception);

            return new ServedFrame(
                status: 503,
                sleepSeconds: $this->sleepSeconds($headers, $moment, frameAvailable: false),
                slot: $slot,
            );
        }

        $etag = '"'.hash('xxh128', $bytes).'"';

        return new ServedFrame(
            status: $this->matches($headers->ifNoneMatch, $etag) ? 304 : 200,
            sleepSeconds: $this->sleepSeconds($headers, $moment, frameAvailable: true),
            bytes: $bytes,
            etag: $etag,
            slot: $slot,
            frame: $frame,
            renderedOnRequest: $renderedOnRequest,
        );
    }

    /*
     * Below its cutoff the device still connects every wake, but does not paint. Sleeping
     * 24 hours, the longest the firmware accepts, spares the nearly empty battery. Without a
     * frame the device sleeps one hour, as after any other failure. Otherwise the schedule
     * decides.
     */
    protected function sleepSeconds(DeviceRequestHeaders $headers, CarbonImmutable $moment, bool $frameAvailable): int
    {
        if ($headers->isBelowBatteryCutoff()) {
            return 24 * 60 * 60;
        }

        if (! $frameAvailable) {
            return 60 * 60;
        }

        return $this->schedule->sleepSeconds($moment, $headers->isButtonPress());
    }

    protected function bytes(RenderedFrame $frame): string
    {
        $bytes = Storage::disk('frames')->get("{$frame->directory}/frame.bin");

        if (strlen($bytes) !== 960_000) {
            throw new RuntimeException("The frame in `{$frame->directory}` has ".strlen($bytes).' bytes instead of 960,000.');
        }

        return $bytes;
    }

    /*
     * The firmware sends back the ETag exactly as it got it, quotes included. A value without
     * quotes or with a weak prefix matches too.
     */
    protected function matches(?string $ifNoneMatch, string $etag): bool
    {
        if ($ifNoneMatch === null) {
            return false;
        }

        $sent = trim(preg_replace('/^W\//', '', trim($ifNoneMatch)), '"');

        return $sent === trim($etag, '"');
    }

    protected function log(DeviceRequestHeaders $headers, CarbonImmutable $moment, ServedFrame $served): void
    {
        $previous = DeviceRequest::query()
            ->where('device_id', $headers->deviceId)
            ->latest('id')
            ->first();

        DeviceRequest::create([
            'requested_at' => $moment->utc(),
            'device_id' => $headers->deviceId,
            'firmware' => $headers->firmware,
            'wake_reason' => $headers->wakeReason,
            'battery_mv' => $headers->batteryMv,
            'rssi' => $headers->rssi,
            'wifi_ms' => $headers->wifiMs,
            'reset_reason' => $headers->resetReason,
            'prev_awake_ms' => $headers->prevAwakeMs,
            'prev_result' => $headers->prevResult,
            'failed_wakes' => $headers->failedWakes,
            'if_none_match' => $headers->ifNoneMatch,
            'status' => $served->status,
            'etag' => $served->etag,
            'sleep_seconds' => $served->sleepSeconds,
            'slot_at' => $served->slot?->utc(),
            'frame' => $served->frame?->directory,
            'rendered_on_request' => $served->renderedOnRequest,
            'previous_request_id' => $previous?->id,
            'seconds_since_previous' => $previous === null ? null : (int) round($previous->requested_at->diffInSeconds($moment, true)),
        ]);
    }
}
