<?php

namespace App\Contacts;

use App\Models\ContactAccount;

/*
 * What one sync of an account found: the cards with a birthday, the members of each list and
 * how many of them have a birthday, the birthdays stored and the birthdays it could not read.
 * `changed` is false when the address book and the list names were the same as at the last
 * stored sync, so nothing was asked or stored; the numbers are then those of that sync.
 */
class ContactsSync
{
    /** @param array<int, string> $problems */
    public function __construct(
        public bool $changed,
        public int $cardsWithBirthday,
        public int $listMembers,
        public int $listBirthdays,
        public int $familyListMembers,
        public int $familyListBirthdays,
        public int $birthdays,
        public int $skippedBirthdays,
        public array $problems = [],
    ) {}

    public static function unchanged(ContactAccount $account): self
    {
        return new self(
            changed: false,
            cardsWithBirthday: $account->cards_with_birthday ?? 0,
            listMembers: $account->list_members ?? 0,
            listBirthdays: $account->list_birthdays ?? 0,
            familyListMembers: $account->family_list_members ?? 0,
            familyListBirthdays: $account->family_list_birthdays ?? 0,
            birthdays: $account->birthdays()->count(),
            skippedBirthdays: $account->skipped_birthdays ?? 0,
            problems: $account->problems ?? [],
        );
    }
}
