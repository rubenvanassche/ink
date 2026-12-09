<?php

namespace App\Weather\Enums;

use App\Frame\Data\Enums\WidgetAccent;

/* The colour codes of the KMI. */
enum WarningLevel: int
{
    case Yellow = 1;
    case Orange = 2;
    case Red = 3;

    public function label(): string
    {
        return match ($this) {
            self::Yellow => 'Code geel',
            self::Orange => 'Code oranje',
            self::Red => 'Code rood',
        };
    }

    public function accent(): WidgetAccent
    {
        return match ($this) {
            self::Yellow => WidgetAccent::Yellow,
            self::Orange => WidgetAccent::Orange,
            self::Red => WidgetAccent::Red,
        };
    }
}
