<?php

namespace App\Preview\TimeTravel;

use App\Frame\Inks\Ink;
use App\Frame\Inks\InkPalette;

/*
 * A page in the ink theme draws every ink in its canonical colour (#FF0000 for red). The
 * "Ink (adapted)" picture of a frame shows each ink in its measured colour, adapted so the
 * white ink is screen white (InkPalette::measured()->adaptedToWhite()). This swaps the canonical
 * colours of the page for those, in the stylesheet, the mix patterns, the icons and the date
 * card drawings, so the widgets the browser draws match the frame picture next to them. It
 * swaps colours only: unlike the real pipeline it does not snap the soft edges of text.
 */
class AdaptInkColoursAction
{
    public function execute(string $html): string
    {
        $palette = InkPalette::measured()->adaptedToWhite();

        $colours = collect(Ink::cases())
            ->mapWithKeys(fn (Ink $ink) => [strtoupper(ltrim($ink->canonicalColour(), '#')) => sprintf('%02X%02X%02X', ...$palette->srgb[$ink->index()])])
            ->all();

        return preg_replace_callback(
            '/(#|%23)([0-9A-Fa-f]{6}|[0-9A-Fa-f]{3})(?![0-9A-Fa-f])/',
            function (array $match) use ($colours) {
                $hex = strtoupper($match[2]);

                if (strlen($hex) === 3) {
                    $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
                }

                return isset($colours[$hex]) ? $match[1].$colours[$hex] : $match[0];
            },
            $html,
        );
    }
}
