<?php

namespace App\Garbage;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/*
 * The garbage collections of the coming two weeks, by local day. A device frame keeps the
 * schedule it read in its snapshot.
 */
class GarbageSchedule extends Data
{
    /** @param array<int, GarbageCollection> $collections */
    public function __construct(
        public string $entity,
        public CarbonImmutable $fetchedAt,
        public array $collections,
    ) {}
}
