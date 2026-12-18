<?php

namespace App\Http\Controllers\Tesserae;

use App\Http\Controllers\Controller;
use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use App\Tesserae\Actions\DecideTesseraeSleepAction;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/*
 * The answer never holds `ota`: with it the firmware would install their signed update. It
 * also leaves out `always_on`, `wake_at` and `logs.upload`, so the device keeps its plain
 * wake, fetch, paint and sleep cycle.
 */
class StatusesController extends Controller
{
    public function store(Request $request, DecideTesseraeSleepAction $decideSleep): JsonResponse
    {
        /** @var TesseraeDevice $device */
        $device = $request->attributes->get('tesseraeDevice');
        $moment = CarbonImmutable::now();

        $sleepSeconds = $decideSleep->execute($device, $moment);

        $device->update(['firmware' => Str::limit((string) $request->json('fw_version'), 100, '') ?: $device->firmware]);

        DeviceRequest::record('status', $device->device_id, 200, [
            'firmware' => $device->firmware,
            'battery_mv' => $this->integer($request->json('battery_mv'), 0, 10_000),
            'rssi' => $this->integer($request->json('rssi'), -150, 0),
            'sleep_seconds' => $sleepSeconds,
        ]);

        $local = $moment->setTimezone(config('frame.schedule.timezone'));

        return response()->json([
            'status' => 200,
            'config' => ['button_wake_s' => 0],
            'next_poll_s' => $sleepSeconds,
            'server_time' => $moment->getTimestamp(),
            'local_time' => $local->toIso8601String(),
            'tz' => $local->getTimezone()->getName(),
            'tz_offset_seconds' => $local->getOffset(),
            'dst_active' => $local->isDST(),
        ]);
    }

    protected function integer(mixed $value, int $min, int $max): ?int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return $number === false ? null : $number;
    }
}
