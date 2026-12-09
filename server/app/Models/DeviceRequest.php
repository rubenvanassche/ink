<?php

namespace App\Models;

use Database\Factories\DeviceRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class DeviceRequest extends Model
{
    /** @use HasFactory<DeviceRequestFactory> */
    use HasFactory;

    use Prunable;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'requested_at' => 'immutable_datetime',
        ];
    }

    /*
     * A failed write never changes the answer to the device.
     *
     * @param array<string, mixed> $attributes
     */
    public static function record(string $endpoint, ?string $deviceId, int $status, array $attributes = []): void
    {
        rescue(fn () => self::create([
            'requested_at' => now()->utc(),
            'endpoint' => $endpoint,
            'device_id' => $deviceId,
            'status' => $status,
            ...$attributes,
        ]));
    }

    /** @return Builder<DeviceRequest> */
    public function prunable(): Builder
    {
        return self::query()->where('requested_at', '<', now()->subWeeks(config('frame.keep_weeks')));
    }
}
