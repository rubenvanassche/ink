<?php

namespace App\Weather;

use RuntimeException;

class WeatherSourceException extends RuntimeException
{
    public static function notConfigured(string $key): self
    {
        return new self("{$key} is not set in config.yaml, so the frame has no weather.");
    }
}
