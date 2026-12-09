<?php

namespace App\Photos;

use App\DataDisk\DataDisk;
use Illuminate\Support\Str;

/*
 * A photo the frame can show: a synced album photo or a sample photo.
 *
 * - `name`: as FrameData names it (`album/<key>/<file>` or a path in the sample photos).
 * - `key`: what the "never show" flag and the choice remember: `album:` and the fingerprint
 *   of the original for an album photo (stable across syncs, edits and albums), `sample:` and
 *   the path for a sample photo.
 */
class FramePhoto
{
    public function __construct(
        public string $name,
        public string $key,
        public int $width,
        public int $height,
        public ?string $takenAt = null,
    ) {}

    public static function sample(string $path): self
    {
        $size = @getimagesize(resource_path("scenarios/photos/{$path}")) ?: [0, 0];

        return new self($path, "sample:{$path}", $size[0], $size[1]);
    }

    public static function isAlbumPhoto(string $name): bool
    {
        return str_starts_with($name, 'album/');
    }

    public static function pathOf(string $name): string
    {
        if (self::isAlbumPhoto($name)) {
            return DataDisk::fromConfig()->photosPath().'/'.Str::after($name, 'album/');
        }

        return resource_path("scenarios/photos/{$name}");
    }

    /** The URL path of the photo in this app, for Chrome and the preview. */
    public static function urlPathOf(string $name): string
    {
        if (self::isAlbumPhoto($name)) {
            return route('albumPhotos.show', ['path' => Str::after($name, 'album/')], false);
        }

        return route('scenarioPhotos.show', ['path' => $name], false);
    }

    /*
     * Size and modification time of the file: a photo downloaded again (after an edit) gets
     * another signature, so faces found in the old file no longer count.
     */
    public static function signatureOf(string $name): ?string
    {
        $path = self::pathOf($name);

        if (! is_file($path)) {
            return null;
        }

        return filesize($path).'-'.filemtime($path);
    }

    public function path(): string
    {
        return self::pathOf($this->name);
    }

    public function urlPath(): string
    {
        return self::urlPathOf($this->name);
    }

    public function signature(): ?string
    {
        return self::signatureOf($this->name);
    }

    public function isSample(): bool
    {
        return ! self::isAlbumPhoto($this->name);
    }
}
