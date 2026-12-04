<?php

namespace App\Frame\DateCards;

use App\Frame\Data\DateCardData;
use Carbon\CarbonImmutable;

/*
 * The review page of the date cards: every card of the product, then the open choices, each
 * card with its name under it. Tiles have fixed positions, so the preview page and the sheets
 * can crop them from one render. Each card shows the widest day number and month it can meet.
 */
class DateCardSheet
{
    public int $width = 1368;

    public int $tileWidth = 200;

    public int $cardHeight = 192;

    protected int $columns = 6;

    protected int $tileHeight = 226;

    protected int $top = 64;

    /** @return array<string, array<int, Decoration>> */
    public function choices(): array
    {
        return [
            'Regen zonder wolk (standaard)' => [Decoration::LightRain, Decoration::Rain, Decoration::HeavyRain],
            'Regen met een kleine wolk' => [Decoration::LightRainCloud, Decoration::RainCloud, Decoration::HeavyRainCloud],
        ];
    }

    /** @return array<int, Decoration> */
    public function christmas(): array
    {
        return [
            Decoration::ChristmasStep1, Decoration::ChristmasStep2, Decoration::ChristmasStep3, Decoration::ChristmasStep4,
            Decoration::ChristmasStep5, Decoration::ChristmasStep6, Decoration::ChristmasEve, Decoration::ChristmasStep7,
        ];
    }

    /**
     * Every tile: the decoration and the top left corner of its card.
     *
     * @return array<int, array{decoration: Decoration, x: int, y: int}>
     */
    public function tiles(): array
    {
        $tiles = [];

        foreach (Decoration::products() as $index => $decoration) {
            $tiles[] = $this->tile($decoration, $index % $this->columns, $this->top + intdiv($index, $this->columns) * $this->tileHeight);
        }

        foreach (array_values($this->choices()) as $row => $decorations) {
            foreach ($decorations as $column => $decoration) {
                $tiles[] = $this->tile($decoration, $column, $this->choiceRowY($row));
            }
        }

        return $tiles;
    }

    /** @return array{decoration: Decoration, x: int, y: int} */
    public function position(Decoration $decoration, bool $choice = false): array
    {
        return collect($this->tiles())
            ->filter(fn (array $tile) => $tile['decoration'] === $decoration)
            ->when($choice, fn ($tiles) => $tiles->filter(fn (array $tile) => $tile['y'] >= $this->choicesTop()))
            ->first();
    }

    /* Where the first card of a row of choices starts, with its label 40 pixels above. */
    public function choiceRowY(int $row): int
    {
        return $this->choicesTop() + 64 + $row * ($this->tileHeight + 40);
    }

    public function choicesTop(): int
    {
        return $this->top + (int) ceil(count(Decoration::products()) / $this->columns) * $this->tileHeight + 40;
    }

    public function productsHeight(): int
    {
        return $this->choicesTop() - 16;
    }

    public function height(): int
    {
        return $this->choiceRowY(count($this->choices())) + 8;
    }

    /* The card a tile shows: the widest day number and month the drawing can meet, with its weekday in 2027. */
    public function sample(Decoration $decoration): DateCardData
    {
        $drawing = $decoration->drawing();

        $day = collect($drawing->days())->sortByDesc(fn (int $day) => CardText::numbers()[$day])->first();
        $month = collect($drawing->months())->sortByDesc(fn (string $month) => CardText::months()[$month])->first();

        $date = CarbonImmutable::create(2027, array_search($month, array_keys(CardText::months()), true) + 1, $day);

        return new DateCardData(ucfirst($date->locale('nl')->dayName), (string) $day, $month, $decoration->value);
    }

    /** @return array{decoration: Decoration, x: int, y: int} */
    protected function tile(Decoration $decoration, int $column, int $y): array
    {
        return ['decoration' => $decoration, 'x' => 24 + $column * 224, 'y' => $y];
    }
}
