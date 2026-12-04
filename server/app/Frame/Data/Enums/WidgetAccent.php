<?php

namespace App\Frame\Data\Enums;

/*
 * The colour of a widget icon. One colour means one severity on the whole frame: the KMI
 * warning codes, the UV index, air quality and pollen all use green, yellow, orange, red and
 * violet from mild to extreme. The ink theme defines what each accent becomes, for example
 * orange as the light orange mix and violet as a mix of red and blue (frame.css).
 */
enum WidgetAccent: string
{
    case Green = 'green';
    case Yellow = 'yellow';
    case Orange = 'orange';
    case Red = 'red';
    case Violet = 'violet';

    /*
     * The usual UV scale: low, moderate, high, very high and extreme.
     */
    public static function fromUvIndex(int $index): self
    {
        return match (true) {
            $index <= 2 => self::Green,
            $index <= 5 => self::Yellow,
            $index <= 7 => self::Orange,
            $index <= 10 => self::Red,
            default => self::Violet,
        };
    }

    /*
     * The European Air Quality Index of Open-Meteo: good up to 20, fair up to 40, moderate
     * up to 60, poor up to 80, very poor up to 100, extremely poor above. Fair and moderate
     * share yellow.
     */
    public static function fromAirQualityIndex(int $index): self
    {
        return match (true) {
            $index <= 20 => self::Green,
            $index <= 60 => self::Yellow,
            $index <= 80 => self::Orange,
            $index <= 100 => self::Red,
            default => self::Violet,
        };
    }

    public static function fromPollenLevel(PollenLevel $level): self
    {
        return match ($level) {
            PollenLevel::Low => self::Green,
            PollenLevel::Moderate => self::Yellow,
            PollenLevel::High => self::Orange,
            PollenLevel::VeryHigh => self::Red,
        };
    }

    public function inkFill(): string
    {
        return "var(--accent-{$this->value})";
    }
}
