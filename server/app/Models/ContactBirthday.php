<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * The birthday of a contact in one of the two lists of config.yaml, and nothing else of the
 * contact: a hash of its UID, its first name and full name (for the label), the date and
 * whether it is in the family list.
 */
class ContactBirthday extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'day' => 'integer',
            'year' => 'integer',
            'family' => 'boolean',
        ];
    }

    /** @return BelongsTo<ContactAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ContactAccount::class, 'contact_account_id');
    }
}
