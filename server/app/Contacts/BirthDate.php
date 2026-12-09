<?php

namespace App\Contacts;

/*
 * The birthday of a contact, without the year when the card has none.
 */
class BirthDate
{
    public function __construct(
        public int $month,
        public int $day,
        public ?int $year = null,
    ) {}
}
