<?php

namespace App\Tesserae\Actions;

use App\Frame\Inks\Ink;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/*
 * The stored frame uses the ink codes of Seeed_GFX. The Tesserae firmware has the same layout
 * (rows from the top, left pixel in the high nibble) but its own codes, and paints any other
 * code black. Each byte holds two pixels, so a table of the 36 possible bytes translates the
 * whole frame in one pass.
 */
class ReadTesseraeFrameAction
{
    public function execute(RenderedFrame $frame): string
    {
        $bytes = Storage::disk('frames')->get("{$frame->directory}/".RenderOutput::Frame->value);

        if (strlen($bytes) !== 960_000) {
            throw new RuntimeException("The frame in `{$frame->directory}` has ".strlen($bytes).' bytes instead of 960,000.');
        }

        [$from, $to] = $this->table();

        if (strspn($bytes, $from) !== strlen($bytes)) {
            throw new RuntimeException("The frame in `{$frame->directory}` holds a nibble that is not an ink code.");
        }

        return strtr($bytes, $from, $to);
    }

    /** @return array{string, string} */
    protected function table(): array
    {
        $codes = [
            Ink::Black->name => 0x0,
            Ink::White->name => 0x1,
            Ink::Yellow->name => 0x2,
            Ink::Red->name => 0x3,
            Ink::Blue->name => 0x5,
            Ink::Green->name => 0x6,
        ];

        $from = '';
        $to = '';

        foreach (Ink::cases() as $left) {
            foreach (Ink::cases() as $right) {
                $from .= chr(($left->code() << 4) | $right->code());
                $to .= chr(($codes[$left->name] << 4) | $codes[$right->name]);
            }
        }

        return [$from, $to];
    }
}
