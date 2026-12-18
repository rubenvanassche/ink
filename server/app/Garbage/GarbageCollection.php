<?php

namespace App\Garbage;

use Spatie\LaravelData\Data;

/*
 * One waste type collected on one local day, with the type as Home Assistant names it.
 */
class GarbageCollection extends Data
{
    public function __construct(
        public string $date,
        public string $type,
    ) {}

    /*
     * The name on the frame: `garbage.names` of config.yaml, then the built in names, compared
     * without regard to case, else the type as Home Assistant names it.
     */
    public function name(): string
    {
        $names = collect([...config('frame.garbage.default_names'), ...(config('frame.garbage.names') ?? [])])
            ->mapWithKeys(fn (string $name, int|string $type) => [$this->key((string) $type) => $name]);

        return $names[$this->key($this->type)] ?? $this->type;
    }

    public function isIgnored(): bool
    {
        return collect(config('frame.garbage.ignore'))
            ->contains(fn (string $type) => $this->key($type) === $this->key($this->type));
    }

    protected function key(string $type): string
    {
        return mb_strtolower(trim($type));
    }
}
