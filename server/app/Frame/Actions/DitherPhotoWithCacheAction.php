<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkMap;
use App\Photos\Faces\Face;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
 * Dithering a photo is the slowest step of a render in PHP, and its result only depends on
 * the photo, the size, the crop, the faces, the ink and dither settings and the dither code.
 * The result is kept on the frames disk under a hash of all of those, so a change to any of
 * them misses. A hit touches the file, so `prune-data-disk` can delete entries that were not
 * used for weeks.
 */
class DitherPhotoWithCacheAction
{
    public function __construct(
        protected DitherPhotoAction $ditherPhoto,
    ) {}

    /**
     * @param  ?array{x: int, y: int, width: int, height: int}  $crop
     * @param  array<int, Face>  $faces
     */
    public function execute(string $photoPath, int $width, int $height, ?array $crop = null, array $faces = []): InkMap
    {
        if (! is_file($photoPath)) {
            return $this->ditherPhoto->execute($photoPath, $width, $height, $crop, $faces);
        }

        $path = Storage::disk('frames')->path("photo-cache/{$this->key($photoPath, $width, $height, $crop, $faces)}.bin");

        if (is_file($path) && filesize($path) === $width * $height) {
            touch($path);

            return new InkMap($width, $height, File::get($path));
        }

        $dithered = $this->ditherPhoto->execute($photoPath, $width, $height, $crop, $faces);

        File::ensureDirectoryExists(dirname($path));

        $temporary = $path.'.'.getmypid().'.tmp';

        File::put($temporary, $dithered->pixels);
        File::move($temporary, $path);

        return $dithered;
    }

    /**
     * @param  ?array{x: int, y: int, width: int, height: int}  $crop
     * @param  array<int, Face>  $faces
     */
    public function key(string $photoPath, int $width, int $height, ?array $crop = null, array $faces = []): string
    {
        return hash('xxh128', json_encode([
            'photo' => hash_file('xxh128', $photoPath),
            'width' => $width,
            'height' => $height,
            'crop' => $crop,
            'palette' => config('inks.palette'),
            'dither' => config('inks.dither'),
            'faces' => array_map(fn (Face $face) => $face->toArray(), $faces),
            'code' => $this->codeVersion(),
            'php' => PHP_VERSION,
            'gd' => GD_VERSION,
        ]));
    }

    private function codeVersion(): string
    {
        return collect([app_path('Frame/Actions/DitherPhotoAction.php'), ...File::glob(app_path('Frame/Inks/*.php'))])
            ->map(fn (string $file) => hash_file('xxh128', $file))
            ->implode(',');
    }
}
