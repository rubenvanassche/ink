<?php

namespace App\Photos\Faces;

class DetectedFaces
{
    /** @param array<int, Face> $faces */
    public function __construct(
        public int $width = 0,
        public int $height = 0,
        public array $faces = [],
        public int $milliseconds = 0,
        public ?string $error = null,
    ) {}
}
