<?php

namespace App\HomeAssistant;

/*
 * A weather entity gives its values in the units of its attributes `temperature_unit`,
 * `wind_speed_unit` and `precipitation_unit`, which follow the unit system of Home Assistant or
 * the choice of the owner. The weather model uses degrees Celsius, km/h and mm.
 */
class HomeAssistantUnits
{
    /** @param array<string, mixed> $attributes */
    public function __construct(protected array $attributes) {}

    public function temperature(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        return match ($this->attributes['temperature_unit'] ?? '°C') {
            '°F' => ((float) $value - 32) * 5 / 9,
            'K' => (float) $value - 273.15,
            default => (float) $value,
        };
    }

    public function windSpeed(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value * match ($this->attributes['wind_speed_unit'] ?? 'km/h') {
            'm/s' => 3.6,
            'mph' => 1.609344,
            'kn' => 1.852,
            'ft/s' => 1.09728,
            default => 1,
        };
    }

    public function precipitation(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        return ($this->attributes['precipitation_unit'] ?? 'mm') === 'in' ? (float) $value * 25.4 : (float) $value;
    }
}
