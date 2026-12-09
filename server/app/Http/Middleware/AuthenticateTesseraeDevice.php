<?php

namespace App\Http\Middleware;

use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Every device request after pairing carries the token, as `Authorization: Bearer` or as
 * `X-Tesserae-Token`. A missing or unknown token is a 401 and a token of another device a
 * 403; the firmware then forgets its token and pairs again.
 */
class AuthenticateTesseraeDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) ($request->bearerToken() ?? $request->header('X-Tesserae-Token'));
        $deviceId = (string) $request->route('deviceId');

        $device = $token === '' ? null : TesseraeDevice::findByToken($token);

        if ($device === null) {
            return $this->refuse($request, $deviceId, 401, 'The token is missing or unknown.');
        }

        if ($device->device_id !== $deviceId) {
            return $this->refuse($request, $deviceId, 403, 'This token belongs to another device.');
        }

        $device->update(['last_seen_at' => now()]);

        $request->attributes->set('tesseraeDevice', $device);

        return $next($request);
    }

    protected function refuse(Request $request, string $deviceId, int $status, string $error): Response
    {
        DeviceRequest::record(last($request->segments()), $deviceId, $status);

        return response()->json(['status' => $status, 'error' => $error], $status);
    }
}
