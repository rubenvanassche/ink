<?php

namespace App\Models;

use App\Device\Enums\PrevResult;
use App\Device\Enums\WakeReason;
use Database\Factories\DeviceRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceRequest extends Model
{
    /** @use HasFactory<DeviceRequestFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'requested_at' => 'immutable_datetime',
            'wake_reason' => WakeReason::class,
            'prev_result' => PrevResult::class,
            'slot_at' => 'immutable_datetime',
            'rendered_on_request' => 'boolean',
            'extra' => 'array',
        ];
    }

    /** @return BelongsTo<DeviceRequest, $this> */
    public function previousRequest(): BelongsTo
    {
        return $this->belongsTo(DeviceRequest::class, 'previous_request_id');
    }

    /*
     * How much longer the device slept than the server asked for. Only a timer wake slept
     * the whole time; a button press or a restart cut the sleep short.
     */
    public function sleepDriftSeconds(): ?int
    {
        if ($this->wake_reason !== WakeReason::Timer) {
            return null;
        }

        if ($this->previousRequest?->sleep_seconds === null) {
            return null;
        }

        return $this->seconds_since_previous - $this->previousRequest->sleep_seconds;
    }

    public function sleepNote(): ?string
    {
        if ($this->sleep_seconds === 24 * 60 * 60 && $this->battery_mv !== null) {
            return "24 hours, battery at {$this->battery_mv} mV";
        }

        if ($this->status === 503) {
            return 'one hour, no frame';
        }

        if ($this->endpoint === 'status' && $this->sleep_seconds === 60) {
            return 'collects the frame rendering now';
        }

        return null;
    }

    /*
     * Our own firmware makes one request per wake. The Tesserae firmware makes several, so
     * the log names the endpoint of each.
     */
    public function requestName(): string
    {
        if ($this->protocol === 'tesserae') {
            return "tesserae {$this->endpoint}";
        }

        return 'frame';
    }

    /*
     * The fields a Tesserae device reported that have no column of their own.
     *
     * @return array<string, string>
     */
    public function reportedDetails(): array
    {
        return collect($this->extra ?? [])
            ->except(['problem', 'answer', 'text'])
            ->map(fn (mixed $value) => is_scalar($value) ? var_export($value, true) : json_encode($value))
            ->map(fn (string $value) => trim($value, "'"))
            ->all();
    }

    /*
     * Everything the owner must see in the log, failed wakes and a low battery alike.
     *
     * @return array<int, string>
     */
    public function problems(): array
    {
        return array_values(array_filter([
            $this->status >= 500 ? "Server answered {$this->status}" : null,
            $this->prev_result?->isFailedWake() ? "Previous wake: {$this->prev_result->value}" : null,
            $this->prev_result === PrevResult::LowBattery ? 'Battery below the cutoff, the panel was not painted' : null,
            str_contains(strtolower($this->reset_reason ?? ''), 'brownout') ? 'Brownout reset' : null,
            $this->failed_wakes > 0 ? "{$this->failed_wakes} failed wakes" : null,
            $this->status >= 400 && $this->status < 500 ? "Server answered {$this->status}" : null,
            $this->extra['problem'] ?? null,
        ]));
    }
}
