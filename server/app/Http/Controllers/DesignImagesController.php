<?php

namespace App\Http\Controllers;

use App\Frame\Rendering\DesignImages;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DesignImagesController extends Controller
{
    public function show(DesignImages $designImages, string $name): BinaryFileResponse
    {
        $path = $designImages->path($name);

        if ($path === null) {
            abort(404);
        }

        return response()->file($path);
    }
}
