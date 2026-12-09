<?php

namespace App\Contacts;

/*
 * The address book of an iCloud account: the home it was found in, its own URL and its
 * ctag, which changes whenever a card in it changes.
 */
class AddressBook
{
    public function __construct(
        public string $home,
        public string $url,
        public ?string $ctag,
    ) {}
}
