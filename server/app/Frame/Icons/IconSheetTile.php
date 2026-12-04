<?php

namespace App\Frame\Icons;

use App\Frame\Data\DayData;
use App\Frame\Data\WidgetData;

class IconSheetTile
{
    public int $x = 0;

    public int $y = 0;

    /**
     * A tile shows icons in their real context: one widget, a band of widgets, or a weekday
     * and a weekend calendar cell side by side.
     *
     * @param  array<int, WidgetData>  $widgets
     * @param  array<int, DayData>  $days
     */
    public function __construct(
        public string $name,
        public string $note,
        public array $widgets = [],
        public array $days = [],
        public ?string $dayIcon = null,
        public ?string $verdict = null,
        public bool $current = false,
        public bool $recommended = false,
    ) {}

    public function width(): int
    {
        if ($this->days !== []) {
            return count($this->days) * 159;
        }

        return count($this->widgets) * 210 + (count($this->widgets) - 1) * 16;
    }

    public function height(): int
    {
        return $this->days !== [] ? 119 : 196;
    }

    /**
     * The part that the preview page enlarges: the icon with the widget title, or the header
     * row of the calendar cells. Null for a band, which is only shown at real size.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}|null
     */
    public function focus(): ?array
    {
        if ($this->days !== []) {
            return [$this->x, $this->y, $this->width(), 42];
        }

        if (count($this->widgets) > 1) {
            return null;
        }

        return [$this->x + 10, $this->y + 8, 150, 72];
    }
}
