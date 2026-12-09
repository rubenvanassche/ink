<?php

namespace App\Photos\Faces;

/*
 * A face the detector found, as a box relative to the photo: 0 to 1 of its width and height,
 * from the top left corner. The box of the MediaPipe detector runs from the eyebrows to the
 * chin; hair and forehead lie above it.
 */
class Face
{
    public function __construct(
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public float $score,
    ) {}

    /** @param array{x: float, y: float, width: float, height: float, score: float} $face */
    public static function fromArray(array $face): self
    {
        return new self((float) $face['x'], (float) $face['y'], (float) $face['width'], (float) $face['height'], (float) $face['score']);
    }

    /** @return array{x: float, y: float, width: float, height: float, score: float} */
    public function toArray(): array
    {
        return [
            'x' => round($this->x, 4),
            'y' => round($this->y, 4),
            'width' => round($this->width, 4),
            'height' => round($this->height, 4),
            'score' => round($this->score, 3),
        ];
    }
}
