<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class CatalogueCardData extends Data
{
    public function __construct(
        public DateCardData $card,
        public string $title,
        public string $caption,
    ) {}
}
