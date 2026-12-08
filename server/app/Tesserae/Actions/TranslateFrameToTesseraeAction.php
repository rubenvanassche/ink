<?php

namespace App\Tesserae\Actions;

use App\Frame\Inks\Ink;
use InvalidArgumentException;

/*
 * The stored frame uses the codes of Seeed_GFX. The Tesserae firmware has the same layout
 * (rows from the top, left pixel in the high nibble) but its own codes, and paints any other
 * code black. Each byte holds two pixels, so a table of the 36 possible bytes translates the
 * whole frame in one pass.
 */
class TranslateFrameToTesseraeAction
{
    public function execute(string $bytes): string
    {
        [$from, $to] = $this->table();

        if (strspn($bytes, $from) !== strlen($bytes)) {
            throw new InvalidArgumentException('The frame holds a nibble that is not an ink code.');
        }

        return strtr($bytes, $from, $to);
    }

    public function code(Ink $ink): int
    {
        return match ($ink) {
            Ink::Black => 0x0,
            Ink::White => 0x1,
            Ink::Yellow => 0x2,
            Ink::Red => 0x3,
            Ink::Blue => 0x5,
            Ink::Green => 0x6,
        };
    }

    /** @return array{string, string} */
    protected function table(): array
    {
        $from = '';
        $to = '';

        foreach (Ink::cases() as $left) {
            foreach (Ink::cases() as $right) {
                $from .= chr(($left->code() << 4) | $right->code());
                $to .= chr(($this->code($left) << 4) | $this->code($right));
            }
        }

        return [$from, $to];
    }
}
