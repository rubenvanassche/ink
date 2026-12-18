<?php

namespace App\Frame\Inks;

final class InkMap
{
    public function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly string $pixels,
    ) {}
}
