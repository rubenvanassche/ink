<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\WidgetAccent;
use App\Frame\Data\Enums\WidgetLayout;
use Spatie\LaravelData\Data;

class WidgetData extends Data
{
    /** @param array<int, string>|null $lines */
    public function __construct(
        public string $icon,
        public string $title,
        public WidgetLayout $layout,
        public ?string $value = null,
        public ?string $sub = null,
        public ?array $lines = null,
        public ?SunData $sun = null,
        public ?RainData $rain = null,
        public ?WidgetAccent $accent = null,
    ) {}
}
