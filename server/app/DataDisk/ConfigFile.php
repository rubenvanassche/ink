<?php

namespace App\DataDisk;

use Carbon\CarbonImmutable;

/*
 * The outcome of applying config.yaml. With errors, the last valid copy applies when there is
 * one (`lastValidAt`), otherwise the built in defaults. `values` holds the keys the applied
 * file sets; every other key has its built in default.
 */
class ConfigFile
{
    /**
     * @param  array<int, string>  $errors
     * @param  array<int, string>  $warnings
     * @param  array<string, mixed>  $values
     */
    public function __construct(
        public string $path,
        public array $errors = [],
        public array $warnings = [],
        public ?CarbonImmutable $lastValidAt = null,
        public array $values = [],
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
