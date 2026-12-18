<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
 * The birthday of a member of the two contact lists of config.yaml, by iCloud account number.
 * Only the names and the date are kept, never the rest of the card.
 */
class ContactBirthday extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'account' => 'integer',
            'month' => 'integer',
            'day' => 'integer',
            'year' => 'integer',
            'family' => 'boolean',
        ];
    }
}
