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
     * The conditions of a Home Assistant weather entity. Home Assistant has no drizzle and no
     * showers; hail becomes sleet and "exceptional" has no icon.
     */
    public static function fromHomeAssistant(string $condition): ?self
    {
        return match ($condition) {
            'sunny' => self::Sunny,
            'clear-night' => self::ClearNight,
            'partlycloudy' => self::PartlyCloudy,
            'cloudy' => self::Cloudy,
            'fog' => self::Fog,
            'rainy', 'pouring' => self::Rain,
            'snowy' => self::Snow,
            'snowy-rainy', 'hail' => self::Sleet,
            'lightning', 'lightning-rainy' => self::Thunderstorm,
            'windy', 'windy-variant' => self::Wind,
            default => null,
        };
    }

    /*
     * The same weather while the sun is down: the sun gives way to the moon, and showers are
     * drawn as rain.
     */
    public function atNight(): self
    {
        return match ($this) {
            self::Sunny => self::ClearNight,
            self::PartlyCloudy => self::PartlyCloudyNight,
            self::Showers => self::Rain,
            default => $this,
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
