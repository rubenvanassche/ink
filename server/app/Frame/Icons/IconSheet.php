<?php

namespace App\Frame\Icons;

use App\Frame\Data\DayData;
use App\Frame\Data\Enums\CalendarColor;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\EventData;
use App\Frame\Data\WidgetData;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Support\Collection;

/*
 * The icon review page: every icon in use and the redesign proposals, each in its real context.
 * Tiles get fixed positions so the preview page can crop and enlarge them from one render.
 */
class IconSheet
{
    public int $width = 1200;

    public function __construct(protected ScenarioRepository $scenarios) {}

    /** @return array<int, IconSheetGroup> */
    public function groups(): array
    {
        $groups = [
            $this->current(),
        ];

        $this->layout($groups);

        return $groups;
    }

    /** @param array<int, IconSheetGroup> $groups */
    public function height(array $groups): int
    {
        $bottom = collect($groups)
            ->flatMap(fn (IconSheetGroup $group) => $group->tiles)
            ->map(fn (IconSheetTile $tile) => $tile->y + $tile->height())
            ->max();

        return $bottom + 24;
    }

    protected function current(): IconSheetGroup
    {
        $weather = collect(WeatherCondition::cases())
            ->map(fn (WeatherCondition $condition) => new IconSheetTile(
                name: $condition->icon(),
                note: "Weer and Morgen: {$condition->label()}",
                widgets: [new WidgetData(
                    icon: $condition->icon(),
                    title: 'Weer',
                    layout: WidgetLayout::Value,
                    value: '5°',
                    sub: "min. 1° · {$condition->label()}",
                )],
            ))
            ->all();

        return new IconSheetGroup(
            'current',
            'Current set',
            'Every icon the frames and the catalogue use, drawn on the pixel grid of its rendered size, in its real context, snapped to the six inks. The weather icons are picked by condition (WeatherCondition::fromWmoCode()).',
            [
                ...$weather,
                $this->widgetTile('sunrise', 'Zon', 'Zon'),
                $this->widgetTile('daylight', 'Daglicht', 'Daglicht'),
                $this->widgetTile('sunglasses', 'Zonkracht, hoog', 'Zonkracht, lenses in the colour of the UV level'),
                $this->widgetTile('umbrella', 'Regen', 'Regen'),
                $this->widgetTile('wind', 'Wind', 'Wind'),
                $this->widgetTile('warning', 'Waarschuwing', 'Waarschuwing (Opgelet)'),
                $this->widgetTile('moon', 'Maan', 'Maan'),
                $this->widgetTile('trash', 'Afval, PMD', 'Afval, PMD and papier'),
                $this->widgetTile('cake', 'Jarig', 'Jarig'),
                $this->widgetTile('air', 'Luchtkwaliteit, slecht', 'Luchtkwaliteit (Lucht), mask in the colour of the level'),
                $this->widgetTile('pollen', 'Pollen, hoog', 'Pollen, flower head in the colour of the level'),
                $this->widgetTile('cutlery', 'Vanavond', 'Vanavond, out of the product for now'),
                $this->widgetTile('cart', 'Boodschappen, veel', 'Boodschappen'),
                $this->widgetTile('battery', 'Batterij', 'Batterij'),
                $this->birthdayTile('cake-small', 'Calendar cell, on the line of the birthday name, 17 px'),
                $this->broomTile('broom', 'Calendar cell, cleaning day, 21 px'),
            ],
        );
    }

    protected function widgetTile(string $icon, string $catalogueTitle, string $note, bool $current = false, bool $recommended = false): IconSheetTile
    {
        return new IconSheetTile(
            name: $icon,
            note: $note,
            widgets: [$this->catalogueWidget($catalogueTitle, $icon)],
            current: $current,
            recommended: $recommended,
        );
    }

    protected function birthdayTile(string $icon, string $note): IconSheetTile
    {
        return new IconSheetTile(
            name: $icon,
            note: $note,
            days: [
                $this->day('18', birthday: 'Nonkel Jan'),
                $this->day('7', weekend: true, birthday: 'Emma'),
            ],
            dayIcon: $icon,
        );
    }

    protected function broomTile(string $icon, string $note): IconSheetTile
    {
        return new IconSheetTile(
            name: $icon,
            note: $note,
            days: [
                $this->day('17', broom: true, event: 'Ouderschapsverlof'),
                $this->day('20', weekend: true, broom: true, event: 'Etentje'),
            ],
            dayIcon: $icon,
        );
    }

    protected function day(string $label, bool $weekend = false, ?string $birthday = null, bool $broom = false, ?string $event = null): DayData
    {
        return new DayData(
            label: $label,
            past: false,
            today: false,
            weekend: $weekend,
            birthday: $birthday,
            broom: $broom,
            bars: [],
            events: $event === null ? [] : [new EventData($event, CalendarColor::Red, false)],
        );
    }

    protected function catalogueWidget(string $title, string $icon): WidgetData
    {
        $widget = clone $this->catalogueWidgets()->get($title);

        $widget->icon = $icon;

        return $widget;
    }

    /** @return Collection<string, WidgetData> */
    protected function catalogueWidgets(): Collection
    {
        return collect($this->scenarios->catalogue()->widgets)
            ->mapWithKeys(fn ($item) => [$item->title => $item->widget]);
    }

    /** @param array<int, IconSheetGroup> $groups */
    protected function layout(array $groups): void
    {
        $margin = 24;
        $gap = 24;
        $y = $margin;

        foreach ($groups as $group) {
            $x = $margin;
            $rowHeight = 0;

            foreach ($group->tiles as $tile) {
                if ($x > $margin && $x + $tile->width() > $this->width - $margin) {
                    $x = $margin;
                    $y += $rowHeight + $gap;
                    $rowHeight = 0;
                }

                $tile->x = $x;
                $tile->y = $y;

                $x += $tile->width() + $gap;
                $rowHeight = max($rowHeight, $tile->height());
            }

            $y += $rowHeight + $gap * 2;
        }
    }
}
