<?php

namespace App\Photos\Faces;

use App\Frame\Rendering\Chrome;

/*
 * Finds faces with the MediaPipe face detector in the Chrome container: Chrome opens the face
 * detection page of this app and runs it on each photo, which it loads from this app too.
 * One page serves a batch of photos, so the model loads once per batch.
 */
class ChromeFaceDetector
{
    public function __construct(protected Chrome $chrome) {}

    /**
     * @param  array<string, string>  $photos  the URL path of each photo, by its frame name
     * @return array<string, ?array<int, Face>> by frame name, null when the search failed
     */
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
                        results.push(null);
                    }
                }

                return JSON.stringify(results);
            })()
            JS;

        $results = json_decode($this->chrome->browsershot(route('faceDetection.show', [], false), 800, 600)
            ->timeout(max(config('services.chrome.timeout'), 30 * count($photos)))
            ->evaluate($script), true);

        return collect(array_keys($photos))
            ->mapWithKeys(fn (string $name, int $index) => [
                $name => isset($results[$index]['faces']) ? array_map(Face::fromArray(...), $results[$index]['faces']) : null,
            ])
            ->all();
    }
}
