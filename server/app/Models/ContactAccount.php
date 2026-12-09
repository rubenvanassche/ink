<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/*
 * One iCloud account of the environment (ICLOUD_<number>_USERNAME) and the state of its last
 * sync. The Apple ID is only kept as a hash, to notice that the number now points to another
 * account. `home_url` is the address book home on the account's partition host, found by
 * discovery. `ctag` and `lists` (the list names of config.yaml) of the last stored sync let
 * the next sync skip the work when nothing changed. The birthdays of the last successful
 * sync stay, also while later syncs fail.
 */
class ContactAccount extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'problems' => 'array',
            'synced_at' => 'immutable_datetime',
            'changed_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<ContactBirthday, $this> */
    public function birthdays(): HasMany
    {
        return $this->hasMany(ContactBirthday::class);
    }
}
