<?php

namespace App\Photos;

/*
 * The public link of an iCloud shared album, as the Photos app copies it:
 * https://photos.icloud.com/shared/album/<code>. The code is the whole secret: anyone with it
 * can see the photos. It is never stored, logged or shown; the database and the folder names
 * only hold `key()`, a hash of it.
 */
class AlbumLink
{
    public static function isValid(string $link): bool
    {
        return self::code($link) !== null;
    }

    public static function isClassic(string $link): bool
    {
        return preg_match('~^https?://(www\.)?icloud\.com/sharedalbum/~i', trim($link)) === 1;
    }

    public static function code(string $link): ?string
    {
        if (preg_match('~^https://photos\.icloud\.com/shared/album/([A-Za-z0-9_-]{10,64})/?$~', trim($link), $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /** A hash of the code, to recognise an album without keeping its link. */
    public static function key(string $link): string
    {
        return substr(hash('sha256', self::code($link) ?? trim($link)), 0, 16);
    }

    /** @return array<int, string> the album links of config.yaml */
    public static function configured(): array
    {
        return collect(config('frame.photos.albums') ?? [])
            ->filter(fn (mixed $link) => is_string($link) && self::isValid($link))
            ->values()
            ->all();
    }
}
