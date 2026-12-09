<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
 * A photo the family never wants on the frame ("Nooit tonen" on the photo page). `key` is the
 * key of App\Photos\FramePhoto: the fingerprint of an album photo, so the flag survives a sync,
 * a new download after an edit and the same picture in a second album.
 */
class HiddenPhoto extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'hidden_at' => 'immutable_datetime',
        ];
    }
}
