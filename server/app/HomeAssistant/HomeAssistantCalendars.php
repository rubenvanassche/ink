<?php

namespace App\HomeAssistant;

use Carbon\CarbonImmutable;
use Throwable;

/*
 * Home Assistant's calendar endpoints, and every assumption this application makes about their
 * answers. Nothing else reads the raw answers. Checked against Home Assistant 2026.12.1 with
 * CalDAV (iCloud) calendars and two other integrations.
 *
 * GET /api/calendars gives a list of {"entity_id": "calendar.x", "name": "..."}.
 *
 * GET /api/calendars/<entity_id>?start=<ISO 8601>&end=<ISO 8601> gives the events that overlap
 * the range, also those that started before it, with repeating events expanded to one entry
 * per occurrence. Every entry has the keys summary, start, end, description, location, uid,
 * recurrence_id, rrule and status; unknown values are null. `start` and `end` hold either
 * {"dateTime": "2026-12-06T20:00:00+01:00"}, in the time zone of Home Assistant, or
 * {"date": "2026-12-06"}, where the end date is the day after the last day. An occurrence of a
 * repeating event shares the `uid` of its series and has a `recurrence_id`; `rrule` stays null.
 * Integrations other than CalDAV may send no `uid` at all, and events whose end equals their
 * start. An unknown entity, or a request without a range, gives HTTP 400 with an empty body.
 * A range of 27 weeks is answered in full, in up to about 6 seconds for a busy calendar.
 */
class HomeAssistantCalendars
{
    public function __construct(protected HomeAssistantClient $client) {}

    /**
     * @return array<string, string> the name of every calendar entity, by entity id
     *
     * @throws HomeAssistantException
     */
    public function all(): array
    {
        $answer = $this->client->get('/api/calendars');

        if (! is_array($answer) || ! array_is_list($answer)) {
            throw HomeAssistantException::unexpectedAnswer('/api/calendars', 'expected a list of calendars.');
        }

        return collect($answer)
            ->filter(fn (mixed $calendar) => is_array($calendar) && is_string($calendar['entity_id'] ?? null))
            ->mapWithKeys(fn (array $calendar) => [$calendar['entity_id'] => (string) ($calendar['name'] ?? $calendar['entity_id'])])
            ->all();
    }

    /**
     * @return array<int, HomeAssistantEvent>
     *
     * @throws HomeAssistantException
     */
    public function events(string $entityId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $path = "/api/calendars/{$entityId}";

        try {
            $answer = $this->client->get($path, [
                'start' => $start->utc()->toIso8601String(),
                'end' => $end->utc()->toIso8601String(),
            ]);
        } catch (HomeAssistantException $exception) {
            if (in_array($exception->status, [400, 404], true)) {
                throw HomeAssistantException::unknownCalendar($entityId, $exception->status);
            }

            throw $exception;
        }

        if (! is_array($answer) || ! array_is_list($answer)) {
            throw HomeAssistantException::unexpectedAnswer($path, 'expected a list of events.');
        }

        return array_map(fn (mixed $event) => $this->event($path, $event), $answer);
    }

    protected function event(string $path, mixed $event): HomeAssistantEvent
    {
        if (! is_array($event) || ! is_array($event['start'] ?? null) || ! is_array($event['end'] ?? null)) {
            throw HomeAssistantException::unexpectedAnswer($path, 'an event has no start or end.');
        }

        $title = trim((string) ($event['summary'] ?? ''));
        $uid = isset($event['uid']) ? (string) $event['uid'] : null;
        $recurrenceId = isset($event['recurrence_id']) ? (string) $event['recurrence_id'] : null;

        if (isset($event['start']['date'])) {
            $start = $this->date($path, $event['start']['date']);
            $end = $this->date($path, $event['end']['date'] ?? null);

            return new HomeAssistantEvent($title, true, $start, $end->max($start->addDay()), $uid, $recurrenceId);
        }

        $start = $this->moment($path, $event['start']['dateTime'] ?? null);
        $end = $this->moment($path, $event['end']['dateTime'] ?? null);

        return new HomeAssistantEvent($title, false, $start, $end->max($start), $uid, $recurrenceId);
    }

    protected function date(string $path, mixed $value): CarbonImmutable
    {
        $date = is_string($value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC') : false;

        if ($date === false || $date === null || $date->format('Y-m-d') !== $value) {
            throw HomeAssistantException::unexpectedAnswer($path, 'an all day event has no valid date.');
        }

        return $date;
    }

    protected function moment(string $path, mixed $value): CarbonImmutable
    {
        if (! is_string($value)) {
            throw HomeAssistantException::unexpectedAnswer($path, 'a timed event has no valid dateTime.');
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            throw HomeAssistantException::unexpectedAnswer($path, 'a timed event has no valid dateTime.');
        }
    }
}
