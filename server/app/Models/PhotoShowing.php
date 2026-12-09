<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
 * The photo a device frame showed: one row per slot (`slot:<moment>`) or button press
 * (`button:<moment>`), so a render of the same slot again shows the same photo. `round`
 * counts the rounds of the choice without repeats (App\Photos\Actions\ChooseFramePhotoAction).
 */
class PhotoShowing extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'shown_at' => 'immutable_datetime',
        ];
    }
}
