<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkMap;
use App\Photos\Faces\Face;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
 * Dithering is the slowest step of a render, so its result is kept on the frames disk under a
 * hash of every input. A hit touches the file, so `prune-data-disk` keeps what is still used.
 */
class DitherPhotoWithCacheAction
{
    public function __construct(
        protected DitherPhotoAction $ditherPhoto,
    ) {}

    /**
     * @param  array{x: int, y: int, width: int, height: int}  $crop
     * @param  array<int, Face>  $faces
     */
    public function execute(string $photoPath, int $width, int $height, array $crop, array $faces = []): InkMap
    {
        $disk = Storage::disk('frames');
        $path = "photo-cache/{$this->key($photoPath, $width, $height, $crop, $faces)}.bin";

        if ($disk->exists($path) && $disk->size($path) === $width * $height) {
            touch($disk->path($path));

            return new InkMap($width, $height, $disk->get($path));
        }

        $dithered = $this->ditherPhoto->execute($photoPath, $width, $height, $crop, $faces);

        $disk->put($path, $dithered->pixels);

        return $dithered;
    }

    /**
     * @param  array{x: int, y: int, width: int, height: int}  $crop
     * @param  array<int, Face>  $faces
     */
    protected function key(string $photoPath, int $width, int $height, array $crop, array $faces): string
    {
        return hash('xxh128', json_encode([
            'photo' => hash_file('xxh128', $photoPath),
            'size' => [$width, $height],
            'crop' => $crop,
            'faces' => array_map(fn (Face $face) => $face->toArray(), $faces),
            'palette' => config('inks.palette'),
            'dither' => config('inks.dither'),
            'version' => config('frame.version') ?? $this->developmentVersion(),
        ]));
    }

    /*
     * The image sets `frame.version` to its commit. Without it (development, tests) the latest
     * change to the dither code stands in, so editing that code dithers again.
     */
    private function developmentVersion(): int
    {
        return max(array_map(filemtime(...), [app_path('Frame/Actions/DitherPhotoAction.php'), ...File::glob(app_path('Frame/Inks/*.php'))]));
    }
}
