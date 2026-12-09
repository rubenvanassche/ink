<?php

namespace App\Photos;

use App\Frame\Rendering\SamplePhotos;
use App\Models\Photo;
use App\Photos\Faces\Face;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * The photos the frame chooses from: the synced photos of the albums in config.yaml, in the
 * order they were taken, the same picture in two albums once. Without them the frame shows
 * the sample photos, whose faces live in `resources/scenarios/photos/faces.json`
 * (`detect-faces --samples`).
 */
class FramePhotos
{
    public function __construct(protected SamplePhotos $samplePhotos) {}

    /** @return array<int, FramePhoto> */
    public function album(): array
    {
        $keys = array_map(AlbumLink::key(...), AlbumLink::configured());

        return Photo::query()
            ->whereHas('album', fn ($query) => $query->whereIn('key', $keys))
            ->orderBy('taken_at')
            ->orderBy('id')
            ->get()
            ->unique('fingerprint')
            ->filter(fn (Photo $photo) => Storage::disk('photos')->exists($photo->file))
            ->map(fn (Photo $photo) => $photo->framePhoto())
            ->values()
            ->all();
    }

    /** @return array<int, FramePhoto> */
    public function samples(): array
    {
        return array_map($this->sample(...), $this->samplePhotos->all());
    }

    public function find(string $name): FramePhoto
    {
        $photo = FramePhoto::isAlbumPhoto($name)
            ? Photo::query()->where('file', Str::after($name, 'album/'))->first()
            : null;

        return $photo?->framePhoto() ?? $this->sample($name);
    }

    protected function sample(string $name): FramePhoto
    {
        $size = @getimagesize(FramePhoto::pathOf($name)) ?: [1200, 690];

        $faces = once(fn () => File::json(resource_path('scenarios/photos/faces.json')))[$name] ?? null;

        return new FramePhoto($name, $size[0], $size[1], $faces === null ? null : array_map(Face::fromArray(...), $faces));
    }
}
