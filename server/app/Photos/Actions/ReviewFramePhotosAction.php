<?php

namespace App\Photos\Actions;

use App\Models\HiddenPhoto;
use App\Models\PhotoFaces;
use App\Models\PhotoShowing;
use App\Photos\Crop\FramePhotoCrops;
use App\Photos\FramePhoto;
use App\Photos\PhotoReview;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/*
 * Judges every photo the frame could show: its stored faces (only those of its current file),
 * its crop at the nominal photo area, the "never show" flag and the last device frame that
 * showed it. A photo is usable when it is not hidden and its crop is not skipped.
 */
class ReviewFramePhotosAction
{
    public function __construct(protected FramePhotoCrops $crops) {}

    /**
     * @param  array<int, FramePhoto>  $photos
     * @return array<int, PhotoReview>
     */
    public function execute(array $photos): array
    {
        $names = array_map(fn (FramePhoto $photo) => $photo->name, $photos);
        $keys = array_map(fn (FramePhoto $photo) => $photo->key, $photos);

        $stored = $this->query(fn () => PhotoFaces::query()->whereIn('photo', $names)->get()->keyBy('photo'));
        $hidden = $this->query(fn () => HiddenPhoto::query()->whereIn('key', $keys)->pluck('hidden_at', 'key'));
        $shown = $this->query(fn () => PhotoShowing::query()->whereIn('photo_key', $keys)->groupBy('photo_key')->selectRaw('photo_key, max(shown_at) as last')->pluck('last', 'photo_key'));

        return array_map(function (FramePhoto $photo) use ($stored, $hidden, $shown) {
            $faces = $stored->get($photo->name);

            $current = $faces !== null && $faces->file_signature === $photo->signature()
                ? $faces->faceList()
                : null;

            return new PhotoReview(
                photo: $photo,
                stored: $faces,
                faces: $current,
                crop: $this->crops->forSize($photo->width, $photo->height, $current),
                hiddenAt: $hidden->has($photo->key) ? CarbonImmutable::parse($hidden->get($photo->key)) : null,
                lastShownAt: $shown->has($photo->key) ? CarbonImmutable::parse($shown->get($photo->key)) : null,
            );
        }, $photos);
    }

    /*
     * A data disk whose tables are not there yet (before prepare-data-disk) judges every photo
     * as never searched, never hidden and never shown.
     */
    private function query(callable $query): Collection
    {
        try {
            return $query();
        } catch (QueryException) {
            return collect();
        }
    }
}
