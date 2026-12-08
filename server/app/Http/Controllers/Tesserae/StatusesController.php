<?php

namespace App\Http\Controllers\Tesserae;

use App\Http\Controllers\Controller;
use App\Models\TesseraeDevice;
use App\Tesserae\Actions\DecideTesseraeSleepAction;
use App\Tesserae\Actions\LogTesseraeRequestAction;
use App\Tesserae\StatusReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/*
 * The answer never holds `ota`: with it the firmware would install their signed update. It
 * also leaves out `always_on`, `wake_at` and `logs.upload`, so the device keeps its plain
 * wake, fetch, paint and sleep cycle.
 */
class StatusesController extends Controller
{
    public function store(Request $request, string $deviceId, DecideTesseraeSleepAction $decideSleep, LogTesseraeRequestAction $logRequest): JsonResponse
    {
        /** @var TesseraeDevice $device */
        $device = $request->attributes->get('tesseraeDevice');
        $moment = CarbonImmutable::now();

        $report = StatusReport::fromBody($request->json()->all());

        $sleepSeconds = $decideSleep->execute($device, $moment, $report->batteryMv);

        if ($report->firmware !== null) {
            $device->update(['firmware' => $report->firmware]);
        }

        $logRequest->execute('status', $deviceId, $moment, 200, [
            'firmware' => $report->firmware ?? $device->firmware,
            'battery_mv' => $report->batteryMv,
            'rssi' => $report->rssi,
            'reset_reason' => $report->resetReason,
            'prev_result' => $report->prevResult,
            'sleep_seconds' => $sleepSeconds,
            'extra' => $report->extra === [] ? null : $report->extra,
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
}
