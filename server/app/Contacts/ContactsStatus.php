<?php

namespace App\Contacts;

use Carbon\CarbonImmutable;

/*
 * The sync state of one iCloud account of the environment, for the preview index. Never the
 * Apple ID or a name.
 */
class ContactsStatus
{
    /**
     * @param  array<int, string>  $missingVariables
     * @param  array<int, string>  $problems
     */
    public function __construct(
        public int $number,
        public array $missingVariables = [],
        public int $birthdays = 0,
        public ?int $cardsWithBirthday = null,
        public ?int $listMembers = null,
        public ?int $listBirthdays = null,
        public ?int $familyListMembers = null,
        public ?int $familyListBirthdays = null,
        public int $skippedBirthdays = 0,
        public array $problems = [],
        public ?CarbonImmutable $syncedAt = null,
        public ?CarbonImmutable $changedAt = null,
        public ?CarbonImmutable $failedAt = null,
        public ?string $error = null,
    ) {}

    public function isFailing(): bool
    {
        if ($this->failedAt === null) {
            return false;
        }

        return $this->syncedAt === null || $this->failedAt->greaterThan($this->syncedAt);
    }
}
