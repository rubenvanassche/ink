<?php

namespace App\HomeAssistant;

use RuntimeException;

/*
 * Every failure of a Home Assistant request, with a message the owner can act on. The token
 * never appears in a message.
 */
class HomeAssistantException extends RuntimeException
{
    public function __construct(string $message, public ?int $status = null)
    {
        parent::__construct($message);
    }

    public static function notConfigured(string $variable): self
    {
        return new self("{$variable} is not set. Add it to the environment of the web and scheduler services.");
    }

    public static function missingKey(string $key, string $consequence): self
    {
        return new self("{$key} is not set in config.yaml, so {$consequence}.");
    }

    public static function unreachable(string $url, string $reason): self
    {
        return new self("Home Assistant at {$url} cannot be reached: {$reason}");
    }

    public static function tokenRefused(int $status): self
    {
        return new self("Home Assistant refused the access token (HTTP {$status}). Make a new long lived access token and set HOME_ASSISTANT_TOKEN.", $status);
    }

    public static function failed(string $path, int $status): self
    {
        return new self("Home Assistant answered HTTP {$status} for {$path}.", $status);
    }

    public static function unexpectedAnswer(string $path, string $problem): self
    {
        return new self("Home Assistant gave an unexpected answer for {$path}: {$problem}");
    }

    public static function unknownCalendar(string $entityId, int $status): self
    {
        return new self("Home Assistant does not know the calendar {$entityId} (HTTP {$status}). Check the entity id in config.yaml against the list of calendars on the preview index.", $status);
    }
}
