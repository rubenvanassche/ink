<?php

namespace App\Device;

use App\Device\Enums\PrevResult;
use App\Device\Enums\WakeReason;
use Illuminate\Http\Request;

/*
 * The headers the firmware sends (docs/ARCHITECTURE.md section 4). A missing or malformed
 * header becomes null, so a firmware bug never costs the device its frame.
 */
class DeviceRequestHeaders
{
    public function __construct(
        public ?string $ifNoneMatch = null,
        public ?string $deviceId = null,
        public ?string $firmware = null,
        public ?WakeReason $wakeReason = null,
        public ?int $batteryMv = null,
        public ?int $rssi = null,
        public ?int $wifiMs = null,
        public ?string $resetReason = null,
        public ?int $prevAwakeMs = null,
        public ?PrevResult $prevResult = null,
        public ?int $failedWakes = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            ifNoneMatch: self::text($request, 'If-None-Match'),
            deviceId: self::text($request, 'X-Device-Id'),
            firmware: self::text($request, 'X-Firmware'),
            wakeReason: WakeReason::tryFrom(strtolower(self::text($request, 'X-Wake-Reason') ?? '')),
            batteryMv: self::integer($request, 'X-Battery-Mv', 0, 10_000),
            rssi: self::integer($request, 'X-Rssi', -150, 0),
            wifiMs: self::integer($request, 'X-Wifi-Ms', 0, 3_600_000),
            resetReason: self::text($request, 'X-Reset-Reason'),
            prevAwakeMs: self::integer($request, 'X-Prev-Awake-Ms', 0, 86_400_000),
            prevResult: PrevResult::tryFrom(strtolower(self::text($request, 'X-Prev-Result') ?? '')),
            failedWakes: self::integer($request, 'X-Failed-Wakes', 0, 1_000_000),
        );
    }

    /*
     * The same test as the firmware, which does not paint below the cutoff. A reading under
     * the plausible minimum is broken (wrong pin, no battery on USB power) and counts as none.
     */
    public function isBelowBatteryCutoff(): bool
    {
        return self::batteryBelowCutoff($this->batteryMv);
    }

    public static function batteryBelowCutoff(?int $millivolts): bool
    {
        if ($millivolts === null) {
            return false;
        }

        if ($millivolts < config('frame.battery.plausible_min_mv')) {
            return false;
        }

        return $millivolts < config('frame.battery.cutoff_mv');
    }

    public function isButtonPress(): bool
    {
        return $this->wakeReason === WakeReason::Button;
    }

    private static function text(Request $request, string $header): ?string
    {
        $value = trim((string) $request->header($header));

        if ($value === '') {
            return null;
        }

        if (strlen($value) > 100) {
            return null;
        }

        if (! preg_match('/^[\x20-\x7E]+$/', $value)) {
            return null;
        }

        return $value;
    }

    private static function integer(Request $request, string $header, int $min, int $max): ?int
    {
        $value = self::text($request, $header);

        if ($value === null) {
            return null;
        }

        if (! preg_match('/^[+-]?\d{1,10}$/', $value)) {
            return null;
        }

        $number = (int) $value;

        if ($number < $min) {
            return null;
        }

        if ($number > $max) {
            return null;
        }

        return $number;
    }
}
