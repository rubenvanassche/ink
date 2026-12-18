<?php

namespace App\Models;

use App\Photos\Faces\Face;
use App\Photos\FramePhoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * One photo of a shared album, mirrored to `<key>/<asset id>.jpg` on the photos disk.
 * `fingerprint` is the checksum of the original, the same in every album; `checksum` is that
 * of the downloaded JPEG. `faces` is null until the face detector searched the file.
 */
class Photo extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'taken_at' => 'immutable_datetime',
            'faces' => 'array',
            'hidden' => 'boolean',
        ];
    }

    /** @return BelongsTo<PhotoAlbum, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(PhotoAlbum::class, 'photo_album_id');
    }

    public function framePhoto(): FramePhoto
    {
        return new FramePhoto(
            name: "album/{$this->file}",
            width: $this->width,
            height: $this->height,
            faces: $this->faces === null ? null : array_map(Face::fromArray(...), $this->faces),
            photo: $this,
        );
    }
}
