<?php

namespace App\Frame\Widgets;

use Carbon\CarbonImmutable;

/*
 * The Dutch wording the widgets share.
 */
class Text
{
    public static function degrees(?float $temperature): string
    {
        if ($temperature === null) {
            return '–';
        }

        $rounded = (int) round($temperature);

        return $rounded < 0 ? '−'.abs($rounded).'°' : "{$rounded}°";
    }

    /*
     * A moment as "15 u" on the whole hour and "15:10" otherwise. The space before "u" does
     * not break, so "u" never ends up alone on a line.
     */
    public static function hour(CarbonImmutable $moment): string
    {
        return $moment->minute === 0 ? "{$moment->hour}\u{00A0}u" : $moment->format('G:i');
    }

    /*
     * A period such as "15:30 – 16:40". It does not break (a line may break after a dash,
     * so a word joiner follows it), so the fit rule of the widget shrinks it to one line.
     */
    public static function period(CarbonImmutable $from, CarbonImmutable $until): string
    {
        return $from->format('G:i')."\u{00A0}–\u{2060}\u{00A0}".$until->format('G:i');
    }

    /* Where the wind comes from, in eight directions. */
    public static function windFrom(float $bearing): string
    {
        $directions = ['noorden', 'noordoosten', 'oosten', 'zuidoosten', 'zuiden', 'zuidwesten', 'westen', 'noordwesten'];

        return $directions[(int) round(fmod($bearing + 360, 360) / 45) % 8];
    }
}
