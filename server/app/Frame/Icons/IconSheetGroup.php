<?php

namespace App\Frame\Icons;

class IconSheetGroup
{
    /** @param array<int, IconSheetTile> $tiles */
    public function __construct(
        public string $key,
        public string $title,
        public string $description,
        public array $tiles,
    ) {}
}
