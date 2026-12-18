<?php

namespace Tests\Support;

use App\Photos\Faces\ChromeFaceDetector;
use App\Photos\Faces\Face;
use RuntimeException;

/*
 * A face detector for tests that never asks Chrome. It answers the faces set per photo name
 * (none by default, null for a failed search) and remembers which photos it was asked about.
 */
class FakeFaceDetector extends ChromeFaceDetector
{
    /** @var array<string, ?array<int, Face>> */
    public array $answers = [];

    /** @var array<int, string> */
    public array $asked = [];

    public ?string $unreachable = null;

    public function __construct() {}

    public function detect(array $photos): array
    {
        if ($this->unreachable !== null) {
            throw new RuntimeException($this->unreachable);
        }

        $this->asked = [...$this->asked, ...array_keys($photos)];

        return collect($photos)->map(fn (string $url, string $name) => array_key_exists($name, $this->answers) ? $this->answers[$name] : [])->all();
    }
}
