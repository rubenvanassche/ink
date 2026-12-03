<?php

namespace App\Frame\Rendering;

class DesignImages
{
    public function path(string $name): ?string
    {
        $file = $name === 'catalogue' ? 'catalogus_datumkaarten-en-widgets' : $name;

        if (! preg_match('/^[\w-]+$/', $file)) {
            return null;
        }

        $path = base_path("../design/png/{$file}.png");

        return is_file($path) ? $path : null;
    }

    public function url(string $name): ?string
    {
        if ($this->path($name) === null) {
            return null;
        }

        return route('preview.design.show', ['name' => $name]);
    }
}
