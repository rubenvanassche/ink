<?php

namespace App\Tesserae\Actions;

use App\Models\DeviceRequest;
use Carbon\CarbonImmutable;
use Throwable;

/*
 * Requests of the Tesserae firmware go into the same device log as our own contract, one row
 * per request. A failed log write never changes the answer to the device.
 */
class LogTesseraeRequestAction
{
    /** @param array<string, mixed> $attributes */
    public function execute(string $endpoint, ?string $deviceId, CarbonImmutable $moment, int $status, array $attributes = []): ?DeviceRequest
    {
        try {
            $previous = $deviceId === null
                ? null
                : DeviceRequest::query()->where('device_id', $deviceId)->latest('id')->first();

            return DeviceRequest::create([
                'requested_at' => $moment->utc(),
                'protocol' => 'tesserae',
                'endpoint' => $endpoint,
                'device_id' => $deviceId,
                'status' => $status,
                'previous_request_id' => $previous?->id,
                'seconds_since_previous' => $previous === null ? null : (int) round($previous->requested_at->diffInSeconds($moment, true)),
                ...$attributes,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
