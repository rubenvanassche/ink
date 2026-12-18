<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Data\Enums\WidgetAccent;
use App\Frame\Data\Enums\WidgetLayout;
use Spatie\LaravelData\Data;

class WidgetData extends Data
{
    /**
     * A widget with a UV index shows the index as its value. A widget with a UV index, an air
     * quality index or a pollen level takes the colour of that level for its icon.
     *
     * @param  array<int, string>|null  $lines
     */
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
        public ?int $uvIndex = null,
        public ?int $airQualityIndex = null,
        public ?PollenLevel $pollenLevel = null,
    ) {
        if ($uvIndex !== null) {
            $this->value ??= (string) $uvIndex;
            $this->accent ??= WidgetAccent::fromUvIndex($uvIndex);
        }

        if ($airQualityIndex !== null) {
            $this->accent ??= WidgetAccent::fromAirQualityIndex($airQualityIndex);
        }

        if ($pollenLevel !== null) {
            $this->accent ??= WidgetAccent::fromPollenLevel($pollenLevel);
        }
    }
}
