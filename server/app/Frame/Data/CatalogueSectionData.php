<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class CatalogueSectionData extends Data
{
    /** @param array<int, CatalogueCardData> $cards */
    public function __construct(
        public string $title,
        public array $cards,
    ) {}
}
