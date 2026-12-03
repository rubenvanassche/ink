<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMap;
use InvalidArgumentException;

class UnpackFrameAction
{
    public function execute(string $bytes, int $width = 1200, int $height = 1600): InkMap
    {
        $expectedLength = intdiv($width * $height, 2);

        if ($width % 2 !== 0) {
            throw new InvalidArgumentException("A frame needs an even width, got {$width}.");
        }

        if (strlen($bytes) !== $expectedLength) {
            throw new InvalidArgumentException("Expected {$expectedLength} bytes, got ".strlen($bytes).'.');
        }

        $pixelPairs = $this->pixelPairsForBytes();

        if (strspn($bytes, implode('', array_keys($pixelPairs))) !== strlen($bytes)) {
            throw new InvalidArgumentException('The frame holds a nibble that is not an ink code.');
        }

        return new InkMap($width, $height, strtr($bytes, $pixelPairs));
    }

    /** @return array<string, string> */
    private function pixelPairsForBytes(): array
    {
        $pairs = [];

        foreach (Ink::cases() as $left) {
            foreach (Ink::cases() as $right) {
                $pairs[chr(($left->code() << 4) | $right->code())] = chr($left->index()).chr($right->index());
            }
        }

        return $pairs;
    }
}
