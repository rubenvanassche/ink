<?php

namespace App\Groceries;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/* The open items of the shopping list, in the order of the list. */
class GroceryList extends Data
{
    /** @param array<int, string> $items */
    public function __construct(
        public CarbonImmutable $fetchedAt,
        public array $items,
    ) {}
}
