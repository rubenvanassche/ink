<?php

namespace App\Http\Controllers\Tesserae;

use App\Http\Controllers\Controller;
use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/*
 * A device without a token announces itself on every wake. It is registered at once and gets
 * a new token. A register with a pairing code gets the same answer: codes are not used.
 */
class DiscoveriesController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $device = TesseraeDevice::query()->firstOrNew(['mac' => strtolower((string) $request->json('mac'))]);

        $device->device_id ??= $this->deviceId((string) $request->json('device_id'));
        $device->firmware = Str::limit((string) $request->json('fw_version'), 100, '') ?: $device->firmware;
        $device->last_seen_at = now();

        $token = $device->issueToken();

        DeviceRequest::record(last($request->segments()), $device->device_id, 200, ['firmware' => $device->firmware]);

        return response()->json([
            'status' => 200,
            'registered' => true,
            'device_token' => $token,
            'device_id' => $device->device_id,
            'config' => [
                'sleep_interval_s' => 3600,
                'button_wake_s' => 0,
            ],
            'server_time' => now()->getTimestamp(),
        ]);
    }

    /*
     * The firmware adopts the id it gets back, so ours is lowercase and safe in a URL
     * (`Seeed_EE02_a1b2c3` becomes `seeed_ee02_a1b2c3`).
     */
    protected function deviceId(string $announced): string
    {
        $id = Str::of($announced)->lower()->replaceMatches('/[^a-z0-9_-]+/', '_')->trim('_-')->limit(32, '')->toString();

        return $id === '' ? 'frame' : $id;
    }
}
