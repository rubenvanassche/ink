<?php

namespace App\Photos;

/*
 * The public link of an iCloud shared album (https://photos.icloud.com/shared/album/<code>).
 * Anyone with the link sees the photos, so it is never stored, logged or shown: the database
 * and the folder names hold `key()`, a hash of it.
 */
class AlbumLink
{
    public static function code(string $link): string
    {
        return basename(rtrim(trim($link), '/'));
    }

    public static function key(string $link): string
    {
        return substr(hash('sha256', self::code($link)), 0, 16);
    }

    /*
     * Replaces the code of every iCloud link in the text with `…`, also links in comments and
     * links of an older form (https://www.icloud.com/sharedalbum/#B0aB…).
     */
    public static function mask(string $text): string
    {
        return preg_replace('~(https?://[a-z0-9.-]*icloud\.com/(?:shared/album/|sharedalbum/)?)[^\s\'",\]}]+~i', '$1…', $text);
    }

    /** @return array<int, string> the album links of config.yaml, which its rules checked */
    public static function configured(): array
    {
        return array_values(config('frame.photos.albums') ?? []);
    }
}
