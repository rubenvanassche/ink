<?php

namespace App\Frame\Widgets;

use App\Frame\Widgets\Providers\AirQualityWidget;
use App\Frame\Widgets\Providers\BatteryWidget;
use App\Frame\Widgets\Providers\BirthdayWidget;
use App\Frame\Widgets\Providers\DaylightWidget;
use App\Frame\Widgets\Providers\GarbageWidget;
use App\Frame\Widgets\Providers\GroceriesWidget;
use App\Frame\Widgets\Providers\MoonWidget;
use App\Frame\Widgets\Providers\PollenWidget;
use App\Frame\Widgets\Providers\RainWidget;
use App\Frame\Widgets\Providers\SunWidget;
use App\Frame\Widgets\Providers\TomorrowWidget;
use App\Frame\Widgets\Providers\TonightWidget;
use App\Frame\Widgets\Providers\UvIndexWidget;
use App\Frame\Widgets\Providers\WarningWidget;
use App\Frame\Widgets\Providers\WeatherWidget;
use App\Frame\Widgets\Providers\WindWidget;

/*
 * Every widget of the catalogue. The order of the cases is the fixed column order of the band,
 * so a widget never jumps between columns.
 */
enum WidgetKind: string
{
    case Weather = 'weer';
    case Warning = 'waarschuwing';
    case Rain = 'regen';
    case Wind = 'wind';
    case Garbage = 'afval';
    case Tomorrow = 'morgen';
    case UvIndex = 'zonkracht';
    case Birthday = 'jarig';
    case Groceries = 'boodschappen';
    case Tonight = 'vanavond';
    case AirQuality = 'lucht';
    case Pollen = 'pollen';
    case Sun = 'zon';
    case Moon = 'maan';
    case Daylight = 'daglicht';
    case Battery = 'batterij';

    public function column(): int
    {
        return array_search($this, self::cases(), true);
    }

    /* Weer always takes the first column and Batterij the last one when it applies. */
    public function isPinned(): bool
    {
        return in_array($this, [self::Weather, self::Battery], true);
    }

    /** @return class-string<WidgetProvider> */
    public function provider(): string
    {
        return match ($this) {
            self::Weather => WeatherWidget::class,
            self::Warning => WarningWidget::class,
            self::Rain => RainWidget::class,
            self::Wind => WindWidget::class,
            self::Garbage => GarbageWidget::class,
            self::Tomorrow => TomorrowWidget::class,
            self::UvIndex => UvIndexWidget::class,
            self::Birthday => BirthdayWidget::class,
            self::Groceries => GroceriesWidget::class,
            self::Tonight => TonightWidget::class,
            self::AirQuality => AirQualityWidget::class,
            self::Pollen => PollenWidget::class,
            self::Sun => SunWidget::class,
            self::Moon => MoonWidget::class,
            self::Daylight => DaylightWidget::class,
            self::Battery => BatteryWidget::class,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::Weather => 'Weer',
            self::Warning => 'Opgelet',
            self::Rain => 'Regen',
            self::Wind => 'Wind',
            self::Garbage => 'Afval',
            self::Tomorrow => 'Morgen',
            self::UvIndex => 'Zonkracht',
            self::Birthday => 'Jarig',
            self::Groceries => 'Boodschappen',
            self::Tonight => 'Vanavond',
            self::AirQuality => 'Lucht',
            self::Pollen => 'Pollen',
            self::Sun => 'Zon',
            self::Moon => 'Maan',
            self::Daylight => 'Daglicht',
            self::Battery => 'Batterij',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Weather, self::Tomorrow => 'weather-cloudy',
            self::Warning => 'warning',
            self::Rain => 'umbrella',
            self::Wind => 'wind',
            self::Garbage => 'trash',
            self::UvIndex => 'sunglasses',
            self::Birthday => 'cake',
            self::Groceries => 'cart',
            self::Tonight => 'cutlery',
            self::AirQuality => 'air',
            self::Pollen => 'pollen',
            self::Sun => 'sunrise',
            self::Moon => 'moon',
            self::Daylight => 'daylight',
            self::Battery => 'battery',
        };
    }
}
