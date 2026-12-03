<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Colour;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMix;
use App\Frame\Inks\InkPalette;

class ChooseInkMixAction
{
    /**
     * The two ink mix whose average colour lies nearest to the target in Oklab. Colours are
     * compared after adapting to the white ink, because the eye adapts to the paper white.
     * Only even levels count: an odd level (other than 1 and 15) leaves an uneven 4 x 4 tile
     * whose clumps show as a visible texture.
     *
     * @param  ?array<int, array{0: Ink, 1: Ink}>  $pairs  only these pairs, every pair when null
     */
    public function execute(string $target, InkPalette $palette, ?array $pairs = null): InkMix
    {
        $inks = $palette->adaptedToWhite();
        $wanted = Colour::linearToOklab(...array_map(Colour::srgbToLinear(...), Colour::hexToSrgb($target)));

        $best = null;
        $bestDistance = INF;

        foreach ($pairs ?? $this->allPairs() as [$base, $over]) {
            for ($level = 2; $level < 16; $level += 2) {
                $mix = new InkMix($base, $over, $level);

                $distance = $this->distance($wanted, Colour::linearToOklab(...$mix->linear($inks)));

                if ($distance < $bestDistance) {
                    $best = $mix;
                    $bestDistance = $distance;
                }
            }
        }

        return $best;
    }

    /** @return array<int, array{0: Ink, 1: Ink}> */
    private function allPairs(): array
    {
        $pairs = [];

        foreach (Ink::cases() as $base) {
            foreach (Ink::cases() as $over) {
                if ($over->index() > $base->index()) {
                    $pairs[] = [$base, $over];
                }
            }
        }

        return $pairs;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $first
     * @param  array{0: float, 1: float, 2: float}  $second
     */
    private function distance(array $first, array $second): float
    {
        return sqrt(($first[0] - $second[0]) ** 2 + ($first[1] - $second[1]) ** 2 + ($first[2] - $second[2]) ** 2);
    }
}
