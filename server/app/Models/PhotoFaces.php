<?php

namespace App\Models;

use App\Photos\Faces\Face;
use Illuminate\Database\Eloquent\Model;

/*
 * The faces the detector found in one photo of the frame, by the photo's frame name
 * (`album/<key>/<file>` or a sample photo path).
 *
 * - `file_signature`: size and modification time of the file that was searched. A photo that
 *   is downloaded again (an edit) gets a new signature, so its old faces no longer count.
 * - `detector`: which detector and settings found them, so a better detector can search again.
 * - `faces`: relative boxes (0 to 1 of the photo's width and height) with their score; null
 *   when the detection failed (`error`).
 */
class PhotoFaces extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'faces' => 'array',
            'detected_at' => 'immutable_datetime',
        ];
    }

    /** @return ?array<int, Face> */
    public function faceList(): ?array
    {
        if ($this->faces === null) {
            return null;
        }

        return array_map(fn (array $face) => Face::fromArray($face), $this->faces);
    }
}
