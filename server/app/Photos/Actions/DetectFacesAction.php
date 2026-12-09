<?php

namespace App\Photos\Actions;

use App\Models\PhotoFaces;
use App\Photos\Faces\DetectedFaces;
use App\Photos\Faces\Face;
use App\Photos\Faces\FaceDetector;
use App\Photos\FramePhoto;
use App\Photos\FramePhotos;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;

/*
 * Searches faces in the photos that need it and stores them (PhotoFaces): the synced album
 * photos and the sample photos without faces of their current file, of the current detector,
 * or with a failed search. With `$all` every photo is searched again. Batches of four photos
 * share one page in Chrome. Nothing here runs during a frame render: a photo without faces is
 * cropped without them.
 */
class DetectFacesAction
{
    public function __construct(
        protected FramePhotos $framePhotos,
        protected FaceDetector $detector,
    ) {}

    /**
     * @param  ?Closure(string): void  $output
     * @return array{searched: int, failed: int, faces: int}
     */
    public function execute(bool $all = false, ?Closure $output = null): array
    {
        $output ??= fn (string $line) => null;

        $photos = collect([...$this->framePhotos->albumFramePhotos(), ...$this->framePhotos->samples()])
            ->filter(fn (FramePhoto $photo) => $all || $this->needsSearch($photo))
            ->values();

        $summary = ['searched' => 0, 'failed' => 0, 'faces' => 0];

        foreach ($photos->chunk(4) as $batch) {
            foreach ($batch as $photo) {
                $output("Searching faces in {$this->label($photo)}...");
            }

            $found = $this->detector->detect($batch->mapWithKeys(fn (FramePhoto $photo) => [$photo->name => $photo->urlPath()])->all());

            foreach ($batch as $photo) {
                $result = $found[$photo->name] ?? new DetectedFaces(error: 'The detector gave no answer for this photo.');

                $this->store($photo, $result);

                $summary['searched']++;

                if ($result->error !== null) {
                    $summary['failed']++;

                    $output("  {$this->label($photo)}: failed: {$result->error}");

                    continue;
                }

                $summary['faces'] += count($result->faces);

                $faces = count($result->faces);

                $output("  {$this->label($photo)}: {$faces} ".Str::plural('face', $faces)." in {$result->milliseconds} ms.");
            }
        }

        return $summary;
    }

    protected function needsSearch(FramePhoto $photo): bool
    {
        $stored = PhotoFaces::query()->where('photo', $photo->name)->first();

        if ($stored === null) {
            return true;
        }

        if ($stored->error !== null) {
            return true;
        }

        if ($stored->detector !== $this->detector->version()) {
            return true;
        }

        return $stored->file_signature !== $photo->signature();
    }

    protected function store(FramePhoto $photo, DetectedFaces $result): void
    {
        PhotoFaces::query()->updateOrCreate(['photo' => $photo->name], [
            'file_signature' => $photo->signature() ?? '',
            'detector' => $this->detector->version(),
            'width' => $result->error === null ? $result->width : null,
            'height' => $result->error === null ? $result->height : null,
            'faces' => $result->error === null ? array_map(fn (Face $face) => $face->toArray(), $result->faces) : null,
            'duration_ms' => $result->milliseconds,
            'error' => $result->error,
            'detected_at' => CarbonImmutable::now(),
        ]);
    }

    /*
     * A sample photo by its path; an album photo only by its number in the list, because its
     * file name is the id of a private photo.
     */
    protected function label(FramePhoto $photo): string
    {
        return $photo->isSample() ? "sample photo {$photo->name}" : 'album photo '.substr(md5($photo->key), 0, 8);
    }
}
