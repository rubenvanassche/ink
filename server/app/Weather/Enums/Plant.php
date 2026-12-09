<?php

namespace App\Weather\Enums;

/* The plants the KMI gives a pollen level for, by their Dutch name. */
enum Plant: string
{
    case Alder = 'els';
    case Ash = 'es';
    case Birch = 'berk';
    case Grass = 'gras';
    case Hazel = 'hazelaar';
    case Mugwort = 'bijvoet';
    case Oak = 'eik';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
