<?php

namespace Tests\Support;

use App\Photos\Faces\DetectedFaces;
use App\Photos\Faces\FaceDetector;
use RuntimeException;

/*
 * A face detector for tests that never asks Chrome. It answers the faces set per photo name
 * (none by default), or an error, and remembers which photos it was asked about.
 */
class FakeFaceDetector implements FaceDetector
{
    /** @var array<string, DetectedFaces> */
    public array $answers = [];

    /** @var array<int, string> */
    public array $asked = [];

    public ?string $unreachable = null;

    public function __construct(public string $detector = 'fake-detector-1') {}

    public function version(): string
    {
        return $this->detector;
    }

    public function detect(array $photos): array
    {
        if ($this->unreachable !== null) {
            throw new RuntimeException($this->unreachable);
        }

        $this->asked = [...$this->asked, ...array_keys($photos)];

        return collect($photos)
            ->map(fn (string $url, string $name) => $this->answers[$name] ?? new DetectedFaces(1200, 800, [], 5))
            ->all();
    }
}
