<?php

namespace App\Device\Enums;

enum PrevResult: string
{
    case Ok = 'ok';
    case Unchanged = 'unchanged';
    case WifiFailed = 'wifi_failed';
    case HttpFailed = 'http_failed';
    case PaintFailed = 'paint_failed';
    case LowBattery = 'low_battery';

    /*
     * The wakes that X-Failed-Wakes counts. A low battery wake is not failed: the server
     * answered, and the device chose not to paint.
     */
    public function isFailedWake(): bool
    {
        return in_array($this, [self::WifiFailed, self::HttpFailed, self::PaintFailed], true);
    }
}
