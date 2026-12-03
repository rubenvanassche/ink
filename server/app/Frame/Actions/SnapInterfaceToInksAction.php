<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Colour;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use RuntimeException;

class SnapInterfaceToInksAction
{
    public function execute(string $pngPath): InkMap
    {
        $image = @imagecreatefrompng($pngPath);

        if ($image === false) {
            throw new RuntimeException("Could not read PNG `{$pngPath}`.");
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $palette = InkPalette::canonical();
        $chromaWeight = (float) config('inks.snap.chroma_weight');
        $strokeShare = (float) config('inks.snap.stroke_share');

        $pixels = str_repeat("\xFF", $width * $height);
        $snapForColour = [];
        $undecided = [];
        $offset = 0;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++, $offset++) {
                $colour = imagecolorat($image, $x, $y);

                $snapForColour[$colour] ??= $this->snap($colour, $palette, $chromaWeight);

                [$ink, $blend] = $snapForColour[$colour];

                $pixels[$offset] = $ink;

                if ($blend !== null && $blend[2] >= $strokeShare && $blend[2] <= 1 - $strokeShare) {
                    $undecided[$offset] = $blend;
                }
            }
        }

        return new InkMap($width, $height, $this->favourStrokes($pixels, $width, $undecided, $strokeShare));
    }

    /*
     * A pixel on the smoothed edge between two inks goes to the ink of the thinner shape, the
     * stroke, as soon as that ink covers `stroke_share` of the pixel. This keeps the strokes of
     * small text whole, dark text on paper and light text on a dark bar alike. The stroke is
     * the ink that covers at most 30 percent of the two inks in the 7 by 7 pixels around it.
     * When neither ink is clearly less common, for example a thick ray close to the edge of
     * a card, the pixel keeps the ink with the larger share.
     *
     * @param  array<int, array{0: int, 1: int, 2: float}>  $undecided  offset => from ink, to ink, share of the to ink
     */
    private function favourStrokes(string $snapped, int $width, array $undecided, float $strokeShare): string
    {
        $pixels = $snapped;
        $height = intdiv(strlen($snapped), $width);

        foreach ($undecided as $offset => [$from, $to, $shareOfTo]) {
            $x = $offset % $width;
            $y = intdiv($offset, $width);
            $left = max(0, $x - 3);
            $length = min($width, $x + 4) - $left;

            $fromCount = 0;
            $toCount = 0;

            for ($row = max(0, $y - 3); $row <= min($height - 1, $y + 3); $row++) {
                $line = substr($snapped, $row * $width + $left, $length);

                $fromCount += substr_count($line, chr($from));
                $toCount += substr_count($line, chr($to));
            }

            if (min($fromCount, $toCount) > 0.3 * ($fromCount + $toCount)) {
                continue;
            }

            [$stroke, $background, $shareOfStroke] = $toCount < $fromCount
                ? [$to, $from, $shareOfTo]
                : [$from, $to, 1 - $shareOfTo];

            $pixels[$offset] = chr($shareOfStroke >= $strokeShare ? $stroke : $background);
        }

        return $pixels;
    }

    /** @return array{0: string, 1: ?array{0: int, 1: int, 2: float}} the ink, and the two inks it blends with the share of the second */
    private function snap(int $colour, InkPalette $palette, float $chromaWeight): array
    {
        $alpha = ($colour >> 24) & 0x7F;

        if ($alpha >= 64) {
            return ["\xFF", null];
        }

        $blend = $this->twoInkBlend([($colour >> 16) & 0xFF, ($colour >> 8) & 0xFF, $colour & 0xFF], $palette);

        if ($blend !== null) {
            return [chr($blend[2] < 0.5 ? $blend[0] : $blend[1]), $blend];
        }

        $oklab = Colour::linearToOklab(
            Colour::srgbToLinear(($colour >> 16) & 0xFF),
            Colour::srgbToLinear(($colour >> 8) & 0xFF),
            Colour::srgbToLinear($colour & 0xFF),
        );

        return [chr($palette->nearest(...$oklab, chromaWeight: $chromaWeight)), null];
    }

    /*
     * Chrome smooths the edges of text and shapes by blending two inks, for example white
     * text on a green bar. Snapping such an edge pixel to the nearest ink can pick a third
     * ink (yellow between green and white). When a colour lies close to the line between
     * two inks, it snaps to one of those two.
     *
     * @param  array{0: int, 1: int, 2: int}  $srgb
     * @return ?array{0: int, 1: int, 2: float} from ink, to ink, share of the to ink
     */
    private function twoInkBlend(array $srgb, InkPalette $palette): ?array
    {
        $best = null;
        $bestResidual = 0.02;

        foreach ($palette->srgb as $from => $fromColour) {
            foreach ($palette->srgb as $to => $toColour) {
                if ($to <= $from) {
                    continue;
                }

                $direction = [];
                $offset = [];

                foreach ([0, 1, 2] as $channel) {
                    $direction[$channel] = ($toColour[$channel] - $fromColour[$channel]) / 255;
                    $offset[$channel] = ($srgb[$channel] - $fromColour[$channel]) / 255;
                }

                $length = $direction[0] ** 2 + $direction[1] ** 2 + $direction[2] ** 2;
                $share = max(0.0, min(1.0, ($offset[0] * $direction[0] + $offset[1] * $direction[1] + $offset[2] * $direction[2]) / $length));

                $residual = ($offset[0] - $share * $direction[0]) ** 2
                    + ($offset[1] - $share * $direction[1]) ** 2
                    + ($offset[2] - $share * $direction[2]) ** 2;

                if ($residual < $bestResidual) {
                    $bestResidual = $residual;
                    $best = [$from, $to, $share];
                }
            }
        }

        return $best;
    }
}
