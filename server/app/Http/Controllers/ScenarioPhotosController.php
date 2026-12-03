<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScenarioPhotosController extends Controller
{
    public function show(string $path): BinaryFileResponse
    {
        $root = realpath(resource_path('scenarios/photos'));

        $file = realpath("{$root}/{$path}");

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
