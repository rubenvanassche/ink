<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/*
 * A racing bike: climbing a cobbled hill for the Ronde van Vlaanderen, both wheels on the
 * slope, and on big cobblestones for Parijs-Roubaix.
 */
class CyclingDrawing extends DateCardDrawing
{
    public function __construct(protected bool $cobbles = false) {}

    public function draw(PixelCanvas $canvas): void
    {
        if ($this->cobbles) {
            for ($row = 0; $row < 3; $row++) {
                for ($x = -12 + ($row % 2) * 13; $x < 196; $x += 26) {
                    $canvas->ellipse($x + 11, 168 + $row * 11, 11, 5, 'light_grey');
                }
            }

            $this->bike($canvas, 114, 146, 0);

            return;
        }

        $slope = atan2(116 - 196, 196 - 50);
        [$ux, $uy] = [cos($slope), sin($slope)];
        $surface = fn (float $x) => 196 + ($x - 50) * $uy / $ux;

        $canvas->polygon([[50, 196], [196, 116], [196, 196]], 'green');

        for ($row = 0; $row < 2; $row++) {
            for ($t = 4 + $row * 7; $t < 170; $t += 14) {
                $x = 50 + $ux * $t - $uy * (4 + $row * 8);
                $y = 196 + $uy * $t + $ux * (4 + $row * 8);
                $canvas->polygon($this->eggPoints($x, $y, 3, 6, rad2deg($slope) + 90), 'light_grey');
            }
        }

        $contact = 100;
        $this->bike($canvas, $contact + $uy * 19, $surface($contact) - $ux * 19, rad2deg($slope));
    }

    public function bleeds(): array
    {
        return ['right', 'bottom', 'left'];
    }

    public function days(): array
    {
        return $this->cobbles ? range(8, 14) : range(1, 7);
    }

    public function months(): array
    {
        return ['april'];
    }

    /* A bike with its rear hub at `$x, $y`, turned `$tilt` degrees (negative climbs). */
    protected function bike(PixelCanvas $canvas, float $x, float $y, float $tilt): void
    {
        $angle = deg2rad($tilt);
        $at = fn (float $dx, float $dy) => [$x + $dx * cos($angle) - $dy * sin($angle), $y + $dx * sin($angle) + $dy * cos($angle)];

        [$rear, $front, $crank, $seat, $head, $saddle, $bar] = [$at(0, 0), $at(64, 0), $at(26, 0), $at(18, -32), $at(56, -30), $at(16, -38), $at(60, -38)];

        $canvas
            ->ring($rear[0], $rear[1], 19, 4, 'white')
            ->ring($front[0], $front[1], 19, 4, 'white')
            ->polyline([$rear, $crank, $seat, $rear], 'yellow', 4)
            ->polyline([$crank, $head, $seat], 'yellow', 4)
            ->polyline([$head, $front], 'yellow', 3)
            ->polyline([$head, $bar, $at(66, -32)], 'white', 3)
            ->line($seat[0], $seat[1], $saddle[0], $saddle[1], 'white', 3)
            ->line($saddle[0] - 6, $saddle[1], $saddle[0] + 6, $saddle[1], 'white', 4)
            ->circle($crank[0], $crank[1], 4, 'white');
    }
}
