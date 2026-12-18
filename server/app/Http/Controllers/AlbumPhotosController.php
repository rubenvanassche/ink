<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
 * A synced album photo, for Chrome and the photo page. The photos disk serves nothing outside
 * its folder.
 */
class AlbumPhotosController extends Controller
{
    public function show(string $path): StreamedResponse
    {
        abort_unless(Storage::disk('photos')->fileExists($path), 404);

        return Storage::disk('photos')->response($path);
    }
}
