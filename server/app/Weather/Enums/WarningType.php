<?php

namespace App\Weather\Enums;

/* What a warning is about, with the word the warning widget uses. */
enum WarningType: string
{
    case Wind = 'wind';
    case Rain = 'rain';
    case SnowOrIce = 'snow-or-ice';
    case Thunder = 'thunder';
    case Fog = 'fog';
    case Cold = 'cold';
    case Heat = 'heat';
    case StormSurge = 'storm-surge';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Wind => 'wind',
            self::Rain => 'regen',
            self::SnowOrIce => 'sneeuw of ijzel',
            self::Thunder => 'onweer',
            self::Fog => 'mist',
            self::Cold => 'koude',
            self::Heat => 'hitte',
            self::StormSurge => 'stormtij',
            self::Other => 'weer',
        };
    }
}
