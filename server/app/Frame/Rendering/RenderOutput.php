<?php

namespace App\Frame\Rendering;

enum RenderOutput: string
{
    case Frame = 'frame.bin';
    case Screen = 'screen.png';
    case Ink = 'ink.png';
    case InkAdapted = 'ink-adapted.png';
    case InkAdaptedReduced = 'ink-adapted-reduced.png';

    /** @return array<int, self> what the ink options page shows of a frame */
    public static function forOptions(): array
    {
        return [self::InkAdapted, self::InkAdaptedReduced];
    }
}
