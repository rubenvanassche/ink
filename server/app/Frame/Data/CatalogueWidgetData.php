<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class CatalogueWidgetData extends Data
{
    public function __construct(
        public WidgetData $widget,
        public string $title,
        public string $caption,
    ) {}
}
