<?php

namespace App\Frame\Icons;

enum WeatherCondition: string
{
    case Sunny = 'sunny';
    case ClearNight = 'clear-night';
    case PartlyCloudy = 'partly-cloudy';
    case PartlyCloudyNight = 'partly-cloudy-night';
    case Cloudy = 'cloudy';
    case Fog = 'fog';
    case Drizzle = 'drizzle';
    case Rain = 'rain';
    case Sleet = 'sleet';
    case Snow = 'snow';
    case Showers = 'showers';
    case Thunderstorm = 'thunderstorm';
    case Wind = 'wind';

    /*
     * The WMO weather codes that Open-Meteo returns. Wind has no code of its own, the weather
     * widget picks it from the wind speed.
     */
    public static function fromWmoCode(int $code, bool $isDay = true): ?self
    {
        return match ($code) {
            0 => $isDay ? self::Sunny : self::ClearNight,
            1, 2 => $isDay ? self::PartlyCloudy : self::PartlyCloudyNight,
            3 => self::Cloudy,
            45, 48 => self::Fog,
            51, 53, 55 => self::Drizzle,
            56, 57, 66, 67 => self::Sleet,
            61, 63, 65 => self::Rain,
            71, 73, 75, 77, 85, 86 => self::Snow,
            80, 81, 82 => $isDay ? self::Showers : self::Rain,
            95, 96, 99 => self::Thunderstorm,
            default => null,
        };
    }

    public function icon(): string
    {
        return "weather-{$this->value}";
    }

    public function label(): string
    {
        return match ($this) {
            self::Sunny => 'zonnig',
            self::ClearNight => 'heldere nacht',
            self::PartlyCloudy => 'half bewolkt',
            self::PartlyCloudyNight => 'half bewolkt, nacht',
            self::Cloudy => 'bewolkt',
            self::Fog => 'mist',
            self::Drizzle => 'motregen',
            self::Rain => 'regen',
            self::Sleet => 'ijzel, natte sneeuw',
            self::Snow => 'sneeuw',
            self::Showers => 'buien',
            self::Thunderstorm => 'onweer',
            self::Wind => 'veel wind',
        };
    }
}
