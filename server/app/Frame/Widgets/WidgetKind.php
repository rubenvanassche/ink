<?php

namespace App\Frame\Widgets;

/*
 * Every widget of the catalogue. The order of the cases is the fixed column order of the band,
 * so a widget never jumps between columns (docs/ARCHITECTURE.md section 10). Afval and
 * Boodschappen arrive in milestone 7; Vanavond is not connected to anything.
 */
enum WidgetKind: string
{
    case Weather = 'weer';
    case Warning = 'waarschuwing';
    case Rain = 'regen';
    case Wind = 'wind';
    case Garbage = 'afval';
    case Tomorrow = 'morgen';
    case UvIndex = 'zonkracht';
    case Birthday = 'jarig';
    case Groceries = 'boodschappen';
    case Tonight = 'vanavond';
    case AirQuality = 'lucht';
    case Pollen = 'pollen';
    case Sun = 'zon';
    case Moon = 'maan';
    case Daylight = 'daglicht';
    case Battery = 'batterij';

    public function column(): int
    {
        return array_search($this, self::cases(), true);
    }

    /*
     * Weer always takes the first column and Batterij the last one when it applies; the
     * scores only decide the columns between them.
     */
    public function isPinned(): bool
    {
        return in_array($this, [self::Weather, self::Battery], true);
    }
}
