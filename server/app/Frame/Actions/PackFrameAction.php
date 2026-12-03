<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMap;
use InvalidArgumentException;

class PackFrameAction
{
    public function execute(InkMap $frame): string
    {
        if ($frame->width % 2 !== 0) {
            throw new InvalidArgumentException("A frame needs an even width, got {$frame->width}.");
        }

        if (strlen($frame->pixels) !== $frame->width * $frame->height) {
            throw new InvalidArgumentException('The frame pixels do not match its width and height.');
        }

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
                $bytes[chr($left->index()).chr($right->index())] = chr(($left->code() << 4) | $right->code());
            }
        }

        return $bytes;
    }
}
