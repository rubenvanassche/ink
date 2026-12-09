<?php

namespace App\Photos;

/*
 * Reads a shared album through its public link. App\Photos\ICloudSharedAlbum is the real one;
 * tests fake the HTTP answers underneath it, or bind their own reader.
 */
interface SharedAlbumReader
{
    /**
     * Every photo of the album with a link to download it. Videos are left out and counted.
     *
     * @throws PhotosException when the album cannot be read, or the answer is empty or broken
     */
    public function read(string $link): AlbumListing;

    /**
     * Downloads the photo to `$path`, complete or not at all.
     *
     * @throws PhotosException
     */
    public function download(AlbumPhoto $photo, string $path): void;
}
