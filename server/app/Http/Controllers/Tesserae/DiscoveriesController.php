<?php

namespace App\Http\Controllers\Tesserae;

use App\Http\Controllers\Controller;
use App\Tesserae\Actions\DiscoverTesseraeDeviceAction;
use App\Tesserae\Actions\LogTesseraeRequestAction;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscoveriesController extends Controller
{
    public function store(Request $request, DiscoverTesseraeDeviceAction $discoverDevice, LogTesseraeRequestAction $logRequest): JsonResponse
    {
        $moment = CarbonImmutable::now();
        $body = $request->json()->all();

        $answer = $discoverDevice->execute($body, $moment);

        $logRequest->execute('discover', $answer->deviceId, $moment, $answer->status, [
            'firmware' => is_string($body['fw_version'] ?? null) ? substr($body['fw_version'], 0, 100) : null,
            'sleep_seconds' => $answer->body['retry_after_s'] ?? null,
            'extra' => array_filter([
                'mac' => $body['mac'] ?? null,
                'announced_id' => $body['device_id'] ?? null,
                'kind' => $body['kind'] ?? null,
                'registered' => $answer->body['registered'] ?? null,
                'problem' => $answer->problem,
            ], fn (mixed $value) => $value !== null),
        ]);

        return $answer->toResponse();
    }
}
