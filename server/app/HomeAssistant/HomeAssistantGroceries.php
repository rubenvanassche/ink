<?php

namespace App\HomeAssistant;

use App\Groceries\GroceryList;
use Carbon\CarbonImmutable;

/*
 * The shopping list from a to-do entity of Home Assistant, and every assumption this
 * application makes about the answer. Nothing else reads it. Checked on 9 December 2026
 * against Home Assistant 2026.12.1 with the Bring! integration (and CalDAV lists, which answer
 * the same way).
 *
 * POST /api/services/todo/get_items?return_response with `entity_id` and `status` gives
 * {"changed_states": [], "service_response": {"<entity>": {"items": [...]}}}. Each item has
 * `uid`, `summary` (the name) and `status` (`needs_action` or `completed`), and may have a
 * `description` (Bring! sends its specification there, often empty). The items come in the
 * order of the list. Without `status` only open items come back; this asks for them by name,
 * and skips any other status anyway. The state of the entity is the number of open items.
 */
class HomeAssistantGroceries
{
    public function __construct(protected HomeAssistantClient $client) {}

    /** @throws HomeAssistantException */
    public function list(CarbonImmutable $moment): GroceryList
    {
        $entity = config('frame.groceries.entity');

        if (blank($entity)) {
            throw HomeAssistantException::missingKey('groceries.entity', 'Boodschappen does not appear');
        }

        $answer = $this->client->callService('todo', 'get_items', ['entity_id' => $entity, 'status' => ['needs_action']], returnResponse: true);

        $items = $answer['service_response'][$entity]['items'] ?? null;

        if (! is_array($items) || ! array_is_list($items)) {
            throw HomeAssistantException::unexpectedAnswer('/api/services/todo/get_items', "expected the items of {$entity}.");
        }

        return new GroceryList($entity, $moment, collect($items)
            ->filter(fn (mixed $item) => is_array($item) && ($item['status'] ?? null) === 'needs_action')
            ->map(fn (array $item) => trim((string) ($item['summary'] ?? '')))
            ->filter(fn (string $name) => $name !== '')
            ->values()
            ->all());
    }
}
