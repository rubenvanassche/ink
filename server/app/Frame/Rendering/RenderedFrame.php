<?php

namespace App\Frame\Rendering;

use App\Frame\Data\FrameData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/*
 * A folder on the frames disk with one render: `frame.bin` for the panel, `ink-adapted.png` to
 * look at, `interface.png` from Chrome, `snapshot.json` with the data it shows and `render.json`.
 */
class RenderedFrame
{
    public function __construct(public string $directory) {}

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

    public function url(string $file): string
    {
        $version = $this->has($file) ? filemtime($this->path($file)) : 0;

        return route('preview.files.show', ['path' => "{$this->directory}/{$file}", 'v' => $version]);
    }

    public function prepare(): void
    {
        Storage::disk('frames')->deleteDirectory($this->directory);
        Storage::disk('frames')->makeDirectory($this->directory);
    }

    public function writeSnapshot(FrameData $frame): void
    {
        Storage::disk('frames')->put("{$this->directory}/snapshot.json", $frame->toJson(JSON_PRETTY_PRINT));
    }

    public function matchesSnapshot(FrameData $frame): bool
    {
        return $this->has('snapshot.json')
            && Storage::disk('frames')->get("{$this->directory}/snapshot.json") === $frame->toJson(JSON_PRETTY_PRINT);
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
}
