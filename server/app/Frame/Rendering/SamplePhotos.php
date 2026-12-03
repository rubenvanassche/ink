<?php

namespace App\Frame\Rendering;

use Illuminate\Support\Facades\File;

class SamplePhotos
{
    /** @return array<int, string> paths relative to the scenario photos folder */
    public function all(): array
    {
        $root = resource_path('scenarios/photos');

        return collect([...File::glob("{$root}/*.jpg"), ...File::glob("{$root}/people/*.jpg")])
            ->map(fn (string $path) => substr($path, strlen($root) + 1))
            ->values()
            ->all();
    }
}
