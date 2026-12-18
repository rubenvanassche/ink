<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RenderedFilesController extends Controller
{
    public function show(string $path): BinaryFileResponse
    {
        $root = realpath(Storage::disk('frames')->path(''));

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

        return response()->file($file, ['Cache-Control' => 'no-cache']);
    }
}
