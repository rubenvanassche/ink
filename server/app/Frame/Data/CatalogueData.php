<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class CatalogueData extends Data
{
    /**
     * @param  array<int, CatalogueSectionData>  $sections
     * @param  array<int, CatalogueWidgetData>  $widgets
     */
    public function __construct(
        public array $sections,
        public array $widgets,
    ) {}
}
