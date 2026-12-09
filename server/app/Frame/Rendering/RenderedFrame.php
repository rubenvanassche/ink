<?php

namespace App\Frame\Rendering;

use App\Frame\Data\FrameData;
use Carbon\CarbonImmutable;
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

    /*
     * Device frames live in a folder per local day, so old frames go away a whole day at a
     * time: `device/2026-12-04/1500` for a slot, `device/2026-12-04/151234-button` for a
     * button press.
     */
    public static function forDeviceSlot(CarbonImmutable $slot): self
    {
        $local = $slot->setTimezone(config('frame.schedule.timezone'));

        return new self("device/{$local->format('Y-m-d')}/{$local->format('Hi')}");
    }

    public static function forButtonPress(CarbonImmutable $moment): self
    {
        $local = $moment->setTimezone(config('frame.schedule.timezone'));

        return new self("device/{$local->format('Y-m-d')}/{$local->format('His')}-button");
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

    /**
     * The width and height of a rendered picture, or the fallback when it is not there yet.
     *
     * @param  array{int, int}  $fallback
     * @return array{int, int}
     */
    public function size(string $file, array $fallback): array
    {
        if (! $this->has($file)) {
            return $fallback;
        }

        [$width, $height] = getimagesize($this->path($file));

        return [$width, $height];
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

    /*
     * A frame rendered from live data keeps the data it showed, so the render can be replayed
     * and a render of the same data is reused.
     */
    public function writeSnapshot(?FrameData $snapshot): void
    {
        if ($snapshot === null) {
            return;
        }

        Storage::disk('frames')->put("{$this->directory}/snapshot.json", $snapshot->toJson(JSON_PRETTY_PRINT));
    }

    public function matchesSnapshot(?FrameData $snapshot): bool
    {
        if ($snapshot === null) {
            return true;
        }

        if (! $this->has('snapshot.json')) {
            return false;
        }

        return Storage::disk('frames')->get("{$this->directory}/snapshot.json") === $snapshot->toJson(JSON_PRETTY_PRINT);
    }

    public function snapshot(): ?FrameData
    {
        if (! $this->has('snapshot.json')) {
            return null;
        }

        return FrameData::from(json_decode(Storage::disk('frames')->get("{$this->directory}/snapshot.json"), true));
    }

    /** @param array<string, mixed> $details */
    public function writeDetails(array $details): void
    {
        Storage::disk('frames')->put("{$this->directory}/render.json", json_encode($details, JSON_PRETTY_PRINT));
    }

    /*
     * Whether the photo of this render was dithered with the photo tuning. Renders from before
     * the tunings recorded none and used the plain dithering, so a new default renders them again.
     */
    public function matchesPhotoTuning(string $tuning): bool
    {
        return ($this->details()['photo_tuning'] ?? 'plain') === $tuning;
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
