<?php

namespace App\Photos;

use RuntimeException;

/*
 * Every failure of reading a shared album, with a message the owner can act on. The link and
 * its code never appear in a message.
 */
class PhotosException extends RuntimeException
{
    public static function invalidLink(): self
    {
        return new self('The album link in photos.albums is not a link of a shared album.');
    }

    public static function albumNotFound(): self
    {
        return new self('iCloud does not know this album link. The album may have been deleted, its public website turned off in the Photos app, or the link in config.yaml is mistyped. The photos of the last sync stay.');
    }

    public static function signInRequired(): self
    {
        return new self('iCloud asks for a sign in to see this album. Turn on "Public Website" for the album in the Photos app.');
    }

    public static function unreachable(string $host, string $reason): self
    {
        return new self("iCloud at {$host} cannot be reached: {$reason}");
    }

    public static function failed(string $what, int $status, ?string $code = null): self
    {
        $code = $code === null ? '' : " ({$code})";

        return new self("iCloud answered HTTP {$status}{$code} when asked for {$what}.");
    }

    public static function unexpectedAnswer(string $what, string $problem): self
    {
        return new self("iCloud gave an unexpected answer for {$what}: {$problem}");
    }

    public static function empty(): self
    {
        return new self('iCloud listed no photos in this album. An empty answer never deletes the local copy: the photos of the last sync stay. To stop showing this album, remove it from photos.albums in config.yaml.');
    }

    public static function incomplete(int $listed, int $counted): self
    {
        return new self("iCloud listed {$listed} items but counts {$counted} in this album, so the listing is incomplete. The photos of the last sync stay.");
    }

    public static function foreignHost(string $host): self
    {
        return new self("iCloud pointed to the host {$host}, which is not an iCloud host. Nothing is asked there.");
    }

    public static function downloadFailed(string $problem): self
    {
        return new self("A photo could not be downloaded: {$problem}");
    }
}
