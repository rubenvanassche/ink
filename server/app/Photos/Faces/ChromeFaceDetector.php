<?php

namespace App\Photos\Faces;

use App\Frame\Rendering\Chrome;
use Throwable;

/*
 * Finds faces with the MediaPipe face detector inside the Chrome container: Chrome opens the
 * face detection page of this app (resources/views/face-detection/show.blade.php) and runs it
 * on each photo, which it loads from this app too. Nothing leaves the home network.
 *
 * One page serves a batch of photos, so the model loads once per batch. A photo that fails
 * gets its error; Chrome that cannot be reached throws.
 */
class ChromeFaceDetector implements FaceDetector
{
    public function __construct(protected Chrome $chrome) {}

    public function version(): string
    {
        return 'mediapipe-tasks-vision-1.2.3 blaze-face-full-range whole+tiles-0.6-0.35 score-0.5';
    }

    public function detect(array $photos): array
    {
        $urls = json_encode(array_values($photos), JSON_UNESCAPED_SLASHES);

        $script = <<<JS
            (async () => {
                const results = [];

                for (const url of {$urls}) {
                    try {
                        results.push(await window.detectFaces(url));
                    } catch (error) {
                        results.push({ error: String(error?.message ?? error) });
                    }
                }

                return JSON.stringify(results);
            })()
            JS;

        $answer = $this->chrome->browsershot(route('faceDetection.show', [], false), 800, 600)
            ->timeout(max(config('services.chrome.timeout'), 30 * count($photos)))
            ->evaluate($script);

        $results = json_decode($answer, true);

        $detected = [];

        foreach (array_keys($photos) as $index => $name) {
            $detected[$name] = $this->result($results[$index] ?? ['error' => 'Chrome gave no answer for this photo.']);
        }

        return $detected;
    }

    /** @param array<string, mixed> $result */
    private function result(array $result): DetectedFaces
    {
        if (isset($result['error'])) {
            return new DetectedFaces(error: $result['error']);
        }

        try {
            return new DetectedFaces(
                width: (int) $result['width'],
                height: (int) $result['height'],
                faces: array_map(fn (array $face) => Face::fromArray($face), $result['faces']),
                milliseconds: (int) $result['ms'],
            );
        } catch (Throwable $exception) {
            return new DetectedFaces(error: "Unexpected answer: {$exception->getMessage()}");
        }
    }
}
