<?php

namespace App\Frame\Rendering;

enum RenderOutput: string
{
    case Frame = 'frame.bin';
    case Screen = 'screen.png';
    case Ink = 'ink.png';
    case InkAdapted = 'ink-adapted.png';
}
