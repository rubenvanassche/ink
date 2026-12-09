<?php

namespace App\DataDisk;

use Carbon\CarbonImmutable;

/*
 * The outcome of applying config.yaml. With errors, the last valid copy applies when there is
 * one (`lastValidAt`), otherwise the built in defaults.
 */
class ConfigFile
{
    /**
     * @param  array<int, string>  $errors
     * @param  array<int, string>  $warnings
     */
    public function __construct(
        public string $path,
        public array $errors = [],
        public array $warnings = [],
        public ?CarbonImmutable $lastValidAt = null,
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
