<?php

namespace App\Alerts\Enums;

enum AlertCondition: string
{
    case SilentDevice = 'silent-device';
    case LowBattery = 'low-battery';

    public function label(): string
    {
        return match ($this) {
            self::SilentDevice => 'Silent device',
            self::LowBattery => 'Low battery',
        };
    }
}
