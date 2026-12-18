<?php

namespace App\Photos;

use App\Models\Photo;
use App\Photos\Faces\Face;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * A photo the frame can show: a synced album photo (`album/<key>/<file>`, with its row) or a
 * sample photo (a path in `resources/scenarios/photos/`, without a row). `faces` is null while
 * the photo was not searched.
 */
class FramePhoto
{
    /** @param ?array<int, Face> $faces */
    public function __construct(
        public string $name,
        public int $width,
        public int $height,
        public ?array $faces = null,
        public ?Photo $photo = null,
    ) {}

    public static function isAlbumPhoto(string $name): bool
    {
        return str_starts_with($name, 'album/');
    }

    public static function pathOf(string $name): string
    {
        if (self::isAlbumPhoto($name)) {
            return Storage::disk('photos')->path(Str::after($name, 'album/'));
        }

        return resource_path("scenarios/photos/{$name}");
    }

    public function path(): string
    {
        return self::pathOf($this->name);
    }

    /** The URL path of the photo in this app, for Chrome and the photo page. */
    public function urlPath(): string
    {
        if (self::isAlbumPhoto($this->name)) {
            return route('albumPhotos.show', ['path' => Str::after($this->name, 'album/')], false);
        }

        return route('scenarioPhotos.show', ['path' => $this->name], false);
    }

    public function isSample(): bool
    {
        return $this->photo === null;
    }

    public function hidden(): bool
    {
        return $this->photo?->hidden ?? false;
    }
}
