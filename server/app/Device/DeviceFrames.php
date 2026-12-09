<?php

namespace App\Device;

use App\Frame\Data\FrameData;
use App\Frame\Rendering\RenderedFrame;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/*
 * The device frames stored on the frames disk, by the moment the panel started to show them:
 * `device/2026-12-04/1500` from 15:00, `device/2026-12-04/153112-button` from 15:31:12.
 */
class DeviceFrames
{
    /*
     * The frame the panel showed at `$moment`: the latest one from that moment or before, on
     * that local day or the day before. Null when none was stored, or it has no snapshot.
     */
    public function shownAt(CarbonImmutable $moment, bool $before = false): ?RenderedFrame
    {
        $local = $moment->setTimezone(config('frame.schedule.timezone'));

        foreach ([$local, $local->subDay()] as $day) {
            $frame = collect(Storage::disk('frames')->directories("device/{$day->format('Y-m-d')}"))
                ->mapWithKeys(fn (string $directory) => [$directory => $this->startsAt($day, basename($directory))])
                ->filter(fn (?CarbonImmutable $start) => $start !== null && ($before ? $start->lessThan($local) : $start->lessThanOrEqualTo($local)))
                ->sort()
                ->keys()
                ->map(fn (string $directory) => new RenderedFrame($directory))
                ->filter(fn (RenderedFrame $frame) => $frame->has('snapshot.json'))
                ->last();

            if ($frame !== null) {
                return $frame;
            }
        }

        return null;
    }

    /*
     * The snapshot of the frame before the one for `$moment`, for the stability bonus.
     */
    public function previousSnapshot(CarbonImmutable $moment): ?FrameData
    {
        return $this->shownAt($moment, before: true)?->snapshot();
    }

    protected function startsAt(CarbonImmutable $day, string $name): ?CarbonImmutable
    {
        if (preg_match('/^(\d{2})(\d{2})(\d{2})?(-button)?$/', $name, $match) !== 1) {
            return null;
        }

        return $day->setTime((int) $match[1], (int) $match[2], (int) ($match[3] ?? 0));
    }
}
