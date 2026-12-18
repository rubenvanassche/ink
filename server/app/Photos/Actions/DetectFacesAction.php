<?php

namespace App\Photos\Actions;

use App\Photos\Faces\ChromeFaceDetector;
use App\Photos\Faces\Face;
use App\Photos\FramePhoto;
use App\Photos\FramePhotos;
use Closure;
use Illuminate\Support\Facades\File;

/*
 * Searches the faces of the album photos that were not searched yet (or of every one with
 * `$all`), four photos per page in Chrome, and stores them on the photo. With `$samples` it
 * searches the sample photos instead and writes their faces to the tracked faces.json.
 */
class DetectFacesAction
{
    public function __construct(
        protected FramePhotos $framePhotos,
        protected ChromeFaceDetector $detector,
    ) {}

    /**
     * @param  Closure(string): void  $report
     * @return array{searched: int, failed: int}
     */
    public function execute(Closure $report, bool $all = false, bool $samples = false): array
    {
        $photos = collect($samples ? $this->framePhotos->samples() : $this->framePhotos->album())
            ->filter(fn (FramePhoto $photo) => $all || $photo->faces === null);

        $failed = 0;

        foreach ($photos->chunk(4) as $batch) {
            $report("Searching faces in {$batch->count()} photos...");

            $found = $this->detector->detect($batch->mapWithKeys(fn (FramePhoto $photo) => [$photo->name => $photo->urlPath()])->all());

            foreach ($batch as $photo) {
                $faces = $found[$photo->name] ?? null;

                if ($faces === null) {
                    $failed++;

                    continue;
                }

                $this->store($photo, array_map(fn (Face $face) => $face->toArray(), $faces));
            }
        }

        return ['searched' => $photos->count(), 'failed' => $failed];
    }

    /** @param array<int, array<string, float>> $faces */
    protected function store(FramePhoto $photo, array $faces): void
    {
        if ($photo->photo !== null) {
            $photo->photo->update(['faces' => $faces]);

            return;
        }

        $path = resource_path('scenarios/photos/faces.json');

        $all = collect(File::json($path))->put($photo->name, $faces)->sortKeys()->all();

        File::put($path, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n");
    }
}
