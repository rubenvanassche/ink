<?php

namespace App\DataDisk;

use App\DataDisk\Enums\ConfigFileSource;
use Carbon\CarbonImmutable;

class ConfigFileStatus
{
    /** @param array<int, string> $errors */
    public function __construct(
        public string $path,
        public ConfigFileSource $source,
        public array $errors = [],
        public ?CarbonImmutable $lastValidAt = null,
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
