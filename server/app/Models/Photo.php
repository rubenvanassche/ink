<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * One photo of a shared album, mirrored to `photos/<file>` on the data disk.
 *
 * - `asset_id`: the stable identifier of the photo in its album (the CloudKit record name of
 *   the asset).
 * - `fingerprint`: the checksum iCloud gives the original file. The same picture in two
 *   albums has the same fingerprint, so the frame shows it once.
 * - `rendition` and `checksum`: which file iCloud served (`original`, `jpeg-full` or
 *   `jpeg-medium`) and its checksum; a new checksum (an edit) downloads the photo again.
 * - `width`, `height`, `bytes`: of the stored file.
 * - `taken_at`: when the photo was taken, as iCloud gives it; `first_seen_at`: the first sync
 *   that found it.
 */
class Photo extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'taken_at' => 'immutable_datetime',
            'first_seen_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PhotoAlbum, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(PhotoAlbum::class, 'photo_album_id');
    }

    /** The photo as FrameData names it: `album/` and the path inside the photos folder. */
    public function framePhoto(): string
    {
        return "album/{$this->file}";
    }
}
