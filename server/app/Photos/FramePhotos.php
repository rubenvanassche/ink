<?php

namespace App\Photos;

use App\DataDisk\DataDisk;
use App\Frame\Rendering\SamplePhotos;
use App\Models\Photo;
use Illuminate\Database\QueryException;

/*
 * The photos a device frame chooses from: the synced photos of the albums in config.yaml, in
 * the order they were taken. The same picture in two albums (the same fingerprint) counts
 * once. Without synced photos (no album yet, or the first sync has not run) the frame keeps
 * the sample photos.
 */
class FramePhotos
{
    public function __construct(protected SamplePhotos $samplePhotos) {}

    /** @return array<int, FramePhoto> */
    public function photos(): array
    {
        $albumPhotos = $this->albumFramePhotos();

        return $albumPhotos === [] ? $this->samples() : $albumPhotos;
    }

    /** @return array<int, FramePhoto> */
    public function samples(): array
    {
        return array_map(fn (string $path) => FramePhoto::sample($path), $this->samplePhotos->all());
    }

    /** @return array<int, string> photos as FrameData names them */
    public function albumPhotos(): array
    {
        return array_map(fn (FramePhoto $photo) => $photo->name, $this->albumFramePhotos());
    }

    /** @return array<int, FramePhoto> */
    public function albumFramePhotos(): array
    {
        $keys = array_map(fn (string $link) => AlbumLink::key($link), AlbumLink::configured());

        if ($keys === []) {
            return [];
        }

        try {
            $photos = Photo::query()
                ->whereHas('album', fn ($query) => $query->whereIn('key', $keys))
                ->orderBy('taken_at')
                ->orderBy('id')
                ->get();
        } catch (QueryException) {
            return [];
        }

        $root = DataDisk::fromConfig()->photosPath();

        return $photos
            ->unique('fingerprint')
            ->filter(fn (Photo $photo) => is_file("{$root}/{$photo->file}"))
            ->map(fn (Photo $photo) => new FramePhoto($photo->framePhoto(), "album:{$photo->fingerprint}", $photo->width, $photo->height, $photo->taken_at?->toIso8601String()))
            ->values()
            ->all();
    }
}
