<?php

namespace App\Tesserae;

use App\Device\Enums\PrevResult;

/*
 * The body of a status post. Fields that mean the same as a header of our own contract get
 * the same column in the device log; everything else is kept as it came, within a size limit.
 * A malformed value becomes null, so a firmware bug never costs the device its answer.
 */
class StatusReport
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        public ?int $batteryMv = null,
        public ?int $rssi = null,
        public ?string $firmware = null,
        public ?string $resetReason = null,
        public ?PrevResult $prevResult = null,
        public array $extra = [],
    ) {}

    /** @param array<mixed> $body */
    public static function fromBody(array $body): self
    {
        $diag = is_array($body['diag'] ?? null) ? $body['diag'] : [];

        $extra = collect($body)
            ->except(['battery_mv', 'rssi', 'fw_version'])
            ->all();

        return new self(
            batteryMv: self::integer($body['battery_mv'] ?? null, 0, 10_000),
            rssi: self::integer($body['rssi'] ?? null, -150, 0),
            firmware: self::text($body['fw_version'] ?? null),
            resetReason: self::text($diag['reset'] ?? null),
            prevResult: self::text($diag['paint_error'] ?? null) === null ? null : PrevResult::PaintFailed,
            extra: strlen(json_encode($extra)) <= 4_000 ? $extra : ['dropped' => 'The rest of the body was over 4,000 characters.'],
        );
    }

    public static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || strlen($value) > 100) {
            return null;
        }

        if (! preg_match('/^[\x20-\x7E]+$/', $value)) {
            return null;
        }

        return $value;
    }

    public static function integer(mixed $value, int $min, int $max): ?int
    {
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        if (! is_int($value)) {
            return null;
        }

        if ($value < $min) {
            return null;
        }

        if ($value > $max) {
            return null;
        }

        return $value;
    }
}
