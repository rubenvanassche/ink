<?php

namespace App\Garbage;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/* The garbage collections of the coming two weeks, by local day. */
class GarbageSchedule extends Data
{
    /** @param array<int, GarbageCollection> $collections */
    public function __construct(
        public CarbonImmutable $fetchedAt,
        public array $collections,
    ) {}
}
