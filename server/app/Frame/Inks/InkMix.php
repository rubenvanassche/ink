<?php

namespace App\Frame\Inks;

use InvalidArgumentException;

/*
 * Two inks mixed in a fixed 4 x 4 tile: `level` of the 16 pixels get the second ink, chosen by
 * the 4 x 4 Bayer matrix (ordered dithering of a flat colour). Level 8 is the 1 pixel checker.
 */
final class InkMix
{
    public function __construct(
        public readonly Ink $base,
        public readonly Ink $over,
        public readonly int $level,
    ) {
        if ($level < 0 || $level > 16) {
            throw new InvalidArgumentException("A mix level runs from 0 to 16, got {$level}.");
        }
    }

    /** @param array{inks: array{0: string, 1: string}, level: int} $config */
    public static function fromConfig(array $config): self
    {
        return new self(Ink::fromConfigKey($config['inks'][0]), Ink::fromConfigKey($config['inks'][1]), $config['level']);
    }

    /** @return array<int, array<int, int>> */
    public static function bayer(): array
    {
        return [
            [0, 8, 2, 10],
            [12, 4, 14, 6],
            [3, 11, 1, 9],
            [15, 7, 13, 5],
        ];
    }

    /** @return array<int, array<int, Ink>> rows of the 4 x 4 tile */
    public function tile(): array
    {
        return array_map(
            fn (array $row) => array_map(fn (int $threshold) => $threshold < $this->level ? $this->over : $this->base, $row),
            self::bayer(),
        );
    }

    public function inkAt(int $x, int $y): Ink
    {
        return self::bayer()[$y & 3][$x & 3] < $this->level ? $this->over : $this->base;
    }

    /**
     * The colour the eye sees from a distance: the average of the inks in linear light.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public function linear(InkPalette $palette): array
    {
        $base = $palette->linear[$this->base->index()];
        $over = $palette->linear[$this->over->index()];
        $share = $this->level / 16;

        return [
            $base[0] + $share * ($over[0] - $base[0]),
            $base[1] + $share * ($over[1] - $base[1]),
            $base[2] + $share * ($over[2] - $base[2]),
        ];
    }

    public function hex(InkPalette $palette): string
    {
        return sprintf('#%02X%02X%02X', ...array_map(Colour::linearToSrgb(...), $this->linear($palette)));
    }

    public function svg(): string
    {
        $rects = '';

        foreach ($this->tile() as $y => $row) {
            foreach ($row as $x => $ink) {
                if ($ink === $this->over) {
                    $rects .= "<rect x='{$x}' y='{$y}' width='1' height='1' fill='{$ink->canonicalColour()}'/>";
                }
            }
        }

        return "<svg xmlns='http://www.w3.org/2000/svg' width='4' height='4' shape-rendering='crispEdges'><rect width='4' height='4' fill='{$this->base->canonicalColour()}'/>{$rects}</svg>";
    }

    public function dataUri(): string
    {
        return 'data:image/svg+xml,'.rawurlencode($this->svg());
    }

    /*
     * A tile for CSS backgrounds. `fixed` anchors every tile to the page origin, so neighbouring
     * shapes continue the same pattern without a seam.
     */
    public function cssBackground(): string
    {
        return "url(\"{$this->dataUri()}\") 0 0 / 4px 4px repeat fixed";
    }

    /*
     * A paint server for SVG fills. The page script gives every SVG that uses it a copy whose
     * transform undoes the SVG's own scale and offset, so the tile lands on whole pixels
     * anchored to the page origin, like the CSS tiles.
     */
    public function svgPattern(string $id): string
    {
        $body = substr($this->svg(), strpos($this->svg(), '>') + 1, -strlen('</svg>'));

        return "<pattern id=\"{$id}\" width=\"4\" height=\"4\" patternUnits=\"userSpaceOnUse\" shape-rendering=\"crispEdges\">".str_replace("'", '"', $body).'</pattern>';
    }
}
