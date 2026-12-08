<?php

namespace App\Tesserae\Actions;

use App\Models\TesseraeDevice;
use App\Tesserae\StatusReport;
use App\Tesserae\TesseraeAnswer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/*
 * A device without a token announces itself here on every wake. It gets a token only after
 * the owner approved it once with `php artisan approve-device`.
 */
class DiscoverTesseraeDeviceAction
{
    /** @param array<mixed> $body */
    public function execute(array $body, CarbonImmutable $moment): TesseraeAnswer
    {
        $mac = $this->mac($body['mac'] ?? null);

        if ($mac === null) {
            return new TesseraeAnswer(400, [
                'status' => 400,
                'error' => 'A real MAC address is required.',
            ], problem: 'Discover without a usable MAC address');
        }

        $announcedId = StatusReport::text($body['device_id'] ?? null);

        $device = TesseraeDevice::query()->firstOrNew(['mac' => $mac]);

        if (! $device->exists) {
            $device->device_id = $this->freeDeviceId($announcedId, $mac);
        }

        $device->fill([
            'announced_id' => $announcedId,
            'kind' => StatusReport::text($body['kind'] ?? null),
            'firmware' => StatusReport::text($body['fw_version'] ?? null) ?? $device->firmware,
            'last_seen_at' => $moment->utc(),
        ])->save();

        if ($device->canCollectToken()) {
            return $this->registered($device, $announcedId, $moment);
        }

        if ($device->approved_at !== null && $device->repair_requested_at === null) {
            $device->update(['repair_requested_at' => $moment->utc()]);
        }

        return $this->waiting($device);
    }

    protected function registered(TesseraeDevice $device, ?string $announcedId, CarbonImmutable $moment): TesseraeAnswer
    {
        $changed = $announcedId !== $device->device_id;

        return new TesseraeAnswer(200, [
            'status' => 200,
            'registered' => true,
            'device_token' => $device->issueToken(),
            'device_id' => $device->device_id,
            'device_id_changed' => $changed,
            'config' => [
                'sleep_interval_s' => 3600,
                'button_wake_s' => 0,
            ],
            'server_time' => $moment->getTimestamp(),
        ], [
            'X-Tesserae-Device-Id' => $device->device_id,
            'X-Tesserae-Device-Id-Changed' => $changed ? 'true' : 'false',
        ], $device->device_id);
    }

    protected function waiting(TesseraeDevice $device): TesseraeAnswer
    {
        $command = "php artisan approve-device {$device->device_id}";
        $repair = $device->approved_at !== null;

        return new TesseraeAnswer(200, [
            'status' => 200,
            'registered' => false,
            'discovered' => true,
            ...($repair ? ['repair_required' => true] : []),
            'retry_after_s' => 60,
            'next_step' => "Run `{$command}` on the server.",
        ], deviceId: $device->device_id, problem: $repair
            ? "Asks to pair again without its token, run `{$command}` to allow it"
            : "Waiting for approval, run `{$command}`");
    }

    /*
     * A MAC address that every unconfigured chip could send would let one device collect the
     * token of another, so a missing or placeholder address is refused.
     */
    protected function mac(mixed $value): ?string
    {
        $mac = strtolower(str_replace('-', ':', StatusReport::text($value) ?? ''));

        if (! preg_match('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/', $mac)) {
            return null;
        }

        if (in_array($mac, ['00:00:00:00:00:00', 'ff:ff:ff:ff:ff:ff'], true)) {
            return null;
        }

        return $mac;
    }

    /*
     * The firmware adopts the id the server returns, so ours is lowercase and safe in a URL,
     * whatever the firmware announced (`Seeed_EE02_a1b2c3` becomes `seeed_ee02_a1b2c3`).
     */
    protected function freeDeviceId(?string $announcedId, string $mac): string
    {
        $suffix = str_replace(':', '', substr($mac, -8));

        $id = Str::of($announcedId ?? '')->lower()->replaceMatches('/[^a-z0-9_-]+/', '_')->trim('_-')->limit(32, '')->toString();

        if (! preg_match('/^[a-z][a-z0-9_-]{1,31}$/', $id)) {
            $id = "tesserae_{$suffix}";
        }

        if (TesseraeDevice::query()->where('device_id', $id)->exists()) {
            $id = Str::limit($id, 25, '')."_{$suffix}";
        }

        return $id;
    }
}
