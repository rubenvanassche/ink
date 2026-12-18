<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMap;
use InvalidArgumentException;

/* Two pixels per byte, the left one in the high nibble, rows from the top: 960,000 bytes for the panel. */
class PackFrameAction
{
    public function execute(InkMap $frame): string
    {
        if (strspn($frame->pixels, "\x00\x01\x02\x03\x04\x05") !== strlen($frame->pixels)) {
            throw new InvalidArgumentException('A frame may only hold inks, not transparent or unknown pixels.');
        }

        return strtr($frame->pixels, $this->bytesForPixelPairs());
    }

    /** @return array<string, string> */
    private function bytesForPixelPairs(): array
    {
        $bytes = [];

        foreach (Ink::cases() as $left) {
            foreach (Ink::cases() as $right) {
                $bytes[chr($left->value).chr($right->value)] = chr(($left->code() << 4) | $right->code());
            }
        }

        return $bytes;
    }
}
