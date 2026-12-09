<?php

namespace App\Photos\Faces;

interface FaceDetector
{
    /** The detector and its settings; stored with the faces, so a new detector searches again. */
    public function version(): string;

    /**
     * @param  array<string, string>  $photos  the URL path of each photo, by its frame name
     * @return array<string, DetectedFaces> by frame name
     */
    public function detect(array $photos): array;
}
