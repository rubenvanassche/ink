<?php

namespace App\Groceries\Actions;

use App\Groceries\GroceryList;
use App\HomeAssistant\HomeAssistantException;
use App\HomeAssistant\HomeAssistantGroceries;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/*
 * The shopping list for a device frame. A refresh asks Home Assistant, at most once per five
 * minutes, and keeps the answer. When Home Assistant fails, the last good list stays in use
 * while it is younger than `groceries.max_age_minutes` (90): that covers one failed hourly
 * render, while a list of several hours old could show things that were bought long ago.
 * After that, or when `groceries.entity` changed, the frame has no list and Boodschappen does
 * not appear.
 */
class GatherGroceriesAction
{
    public function __construct(protected HomeAssistantGroceries $source) {}

    public function execute(CarbonImmutable $moment, bool $refresh = false): ?GroceryList
    {
        if ($refresh) {
            $this->refresh();
        }

        $list = $this->stored();

        if ($list === null || $list->entity !== config('frame.groceries.entity')) {
            return null;
        }

        if ($list->fetchedAt->addMinutes(config('frame.groceries.max_age_minutes'))->lessThan($moment)) {
            return null;
        }

        return $list;
    }

    public function stored(): ?GroceryList
    {
        $stored = Cache::get('groceries:list');

        return $stored === null ? null : GroceryList::from(json_decode($stored, true));
    }

    /** @return ?array{message: string, at: string} */
    public function lastError(): ?array
    {
        return Cache::get('groceries:error');
    }

    protected function refresh(): void
    {
        $stored = $this->stored();

        if ($stored !== null && $stored->entity === config('frame.groceries.entity') && $stored->fetchedAt->between(now()->subMinutes(5), now())) {
            return;
        }

        try {
            $list = $this->source->list(CarbonImmutable::now());
        } catch (HomeAssistantException $exception) {
            Cache::forever('groceries:error', ['message' => $exception->getMessage(), 'at' => now()->toIso8601String()]);

            return;
        }

        Cache::forever('groceries:list', $list->toJson());
        Cache::forget('groceries:error');
    }
}
