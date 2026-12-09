<?php

namespace App\Groceries;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/*
 * The open items of the shopping list, in the order of the list. Completed items are never in
 * it. A device frame keeps the list it read in its snapshot.
 */
class GroceryList extends Data
{
    /** @param array<int, string> $items */
    public function __construct(
        public string $entity,
        public CarbonImmutable $fetchedAt,
        public array $items,
    ) {}
}
