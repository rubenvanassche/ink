<?php

namespace App\Http\Middleware;

use App\Models\TesseraeDevice;
use App\Tesserae\Actions\LogTesseraeRequestAction;
use Carbon\CarbonImmutable;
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
    public function __construct(protected LogTesseraeRequestAction $logRequest) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?? $request->header('X-Tesserae-Token');
        $deviceId = (string) $request->route('deviceId');

        $device = is_string($token) && $token !== '' ? TesseraeDevice::findByToken($token) : null;

        if ($device === null) {
            return $this->refuse($request, $deviceId, 401, 'The token is missing or unknown.');
        }

        if ($device->device_id !== $deviceId) {
            return $this->refuse($request, $deviceId, 403, 'This token belongs to another device.');
        }

        $device->update([
            'token_used_at' => $device->token_used_at ?? CarbonImmutable::now()->utc(),
            'last_seen_at' => CarbonImmutable::now()->utc(),
        ]);

        $request->attributes->set('tesseraeDevice', $device);

        return $next($request);
    }

    protected function refuse(Request $request, string $deviceId, int $status, string $error): Response
    {
        $this->logRequest->execute(last(explode('/', $request->path())), $deviceId, CarbonImmutable::now(), $status, [
            'extra' => ['problem' => $error],
        ]);

        return response()->json(['status' => $status, 'error' => $error], $status);
    }
}
