<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/*
 * One iCloud shared album of `photos.albums` and the state of its last sync. The album is
 * known by `key`, a hash of the code in its link (App\Photos\AlbumLink); the link itself is
 * never stored. Its photos live in `photos/<key>/` on the data disk. The photos of the last
 * successful sync stay while later syncs fail.
 */
class PhotoAlbum extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'immutable_datetime',
            'changed_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<Photo, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }
}
