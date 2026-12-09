<?php

namespace App\HomeAssistant;

use App\Groceries\GroceryList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

/*
 * The open items of the to-do entity of `groceries.entity` (the Bring! list), through
 * `todo.get_items`, in the order of the list.
 */
class HomeAssistantGroceries
{
    public function stored(): StoredAnswer
    {
        return new StoredAnswer('home-assistant:groceries:'.config('frame.groceries.entity'), GroceryList::class, pauseMinutes: 5, keepMinutes: 90);
    }

    public function fresh(): ?GroceryList
    {
        return $this->stored()->fresh(fn () => $this->list(CarbonImmutable::now()));
    }

    public function list(CarbonImmutable $moment): GroceryList
    {
        $entity = config('frame.groceries.entity');

        if (blank($entity)) {
            throw new HomeAssistantException('groceries.entity is not set in config.yaml, so Boodschappen does not appear.');
        }

        $items = Http::homeAssistant()
            ->post('/api/services/todo/get_items?return_response', ['entity_id' => $entity, 'status' => ['needs_action']])
            ->json('service_response')[$entity]['items'] ?? [];

        return new GroceryList($moment, collect($items)
            ->map(fn (array $item) => trim($item['summary']))
            ->reject(fn (string $name) => $name === '')
            ->values()
            ->all());
    }
}
