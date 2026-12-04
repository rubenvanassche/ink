<?php

namespace App\Frame\Rendering;

use Illuminate\Support\Facades\Storage;

class RenderedFrame
{
    public function __construct(public string $directory) {}

    /** @param array<string, string> $options */
    public static function for(string $name, array $options = [], ?string $photo = null): self
    {
        $defaults = collect(config('frame.ink_theme.options'))
            ->map(fn (array $definition) => $definition['default'])
            ->all();

        $options = [...$defaults, ...$options];

        ksort($defaults);
        ksort($options);

        $variant = $options === $defaults && $photo === null
            ? 'default'
            : substr(md5(json_encode([$options, $photo])), 0, 12);

        return new self("{$name}/{$variant}");
    }

    public static function forPhoto(string $photo, int $width = 1200, int $height = 690): self
    {
        return new self('photos/'.str_replace(['/', '.'], '-', $photo)."-{$width}x{$height}");
    }

    public function path(string $file): string
    {
        return Storage::disk('frames')->path("{$this->directory}/{$file}");
    }

    public function has(string $file): bool
    {
        return Storage::disk('frames')->exists("{$this->directory}/{$file}");
    }

    /** @param array<int, RenderOutput> $outputs */
    public function hasOutputs(array $outputs): bool
    {
        return collect($outputs)->every(fn (RenderOutput $output) => $this->has($output->value));
    }

    public function url(string $file): string
    {
        $version = $this->has($file) ? filemtime($this->path($file)) : 0;

        return route('preview.files.show', ['path' => "{$this->directory}/{$file}", 'v' => $version]);
    }

    /*
     * A render replaces the whole folder, so no file of an earlier render with other
     * outputs stays behind next to the new ones.
     */
    public function prepare(): void
    {
        Storage::disk('frames')->deleteDirectory($this->directory);
        Storage::disk('frames')->makeDirectory($this->directory);
    }

    /** @param array<string, mixed> $details */
    public function writeDetails(array $details): void
    {
        Storage::disk('frames')->put("{$this->directory}/render.json", json_encode($details, JSON_PRETTY_PRINT));
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        if (! $this->has('render.json')) {
            return [];
        }

        return json_decode(Storage::disk('frames')->get("{$this->directory}/render.json"), true);
    }
}
