<?php

namespace App\HomeAssistant;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/*
 * The events of a calendar entity that overlap a range, repeating events expanded, through
 * `GET /api/calendars/<entity>` (docs/ARCHITECTURE.md section 7). Some integrations send events
 * that end when they start, so an end never comes before the start.
 */
class HomeAssistantCalendars
{
    /** @return array<int, HomeAssistantEvent> */
    public function events(string $entityId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        try {
            $events = Http::homeAssistant()->get("/api/calendars/{$entityId}", [
                'start' => $start->utc()->toIso8601String(),
                'end' => $end->utc()->toIso8601String(),
            ])->json();
        } catch (RequestException $exception) {
            if (in_array($exception->response->status(), [400, 404], true)) {
                throw new HomeAssistantException("Home Assistant does not know the calendar {$entityId} (HTTP {$exception->response->status()}). Check the entity id in config.yaml.");
            }

            throw $exception;
        }

        return array_map(fn (array $event) => $this->event($event), $events);
    }

    /** @param array<string, mixed> $event */
    protected function event(array $event): HomeAssistantEvent
    {
        $title = trim((string) ($event['summary'] ?? ''));

        if (isset($event['start']['date'])) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $event['start']['date'], 'UTC');
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $event['end']['date'], 'UTC');

            return new HomeAssistantEvent($title, true, $start, $end->max($start->addDay()), $event['uid'] ?? null, $event['recurrence_id'] ?? null);
        }

        $start = CarbonImmutable::parse($event['start']['dateTime'])->utc();
        $end = CarbonImmutable::parse($event['end']['dateTime'])->utc();

        return new HomeAssistantEvent($title, false, $start, $end->max($start), $event['uid'] ?? null, $event['recurrence_id'] ?? null);
    }
}
