<?php

namespace App\Photos\Crop;

enum SkipReason: string
{
    case TooSmall = 'too_small';
    case FacesTooFarApart = 'faces_too_far_apart';
    case FaceTooLarge = 'face_too_large';

    public function label(): string
    {
        return match ($this) {
            self::TooSmall => 'Too small: the photo would be enlarged too much',
            self::FacesTooFarApart => 'The faces do not fit together in the photo area',
            self::FaceTooLarge => 'The face is larger than the photo area',
        };
    }
}
