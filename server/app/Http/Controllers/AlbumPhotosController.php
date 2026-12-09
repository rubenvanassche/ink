<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/*
 * A synced album photo from the photos folder of the data disk, for the frame page that Chrome
 * renders in the screen theme. Nothing outside that folder is served.
 */
class AlbumPhotosController extends Controller
{
    public function show(string $path): BinaryFileResponse
    {
        $root = realpath(config('frame.data_path').'/photos');

        $file = $root === false ? false : realpath("{$root}/{$path}");

        if ($file === false) {
            abort(404);
        }

        if (! str_starts_with($file, $root.DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        if (! is_file($file)) {
            abort(404);
        }

        return response()->file($file);
    }
}
