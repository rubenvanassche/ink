<?php

namespace App\Tesserae\Enums;

/*
 * What the frame request of a wake answered. The status post of the same wake decides the
 * sleep time from it, because the frame request itself carries no sleep time.
 */
enum FrameAnswer: string
{
    case SlotFrame = 'slot_frame';
    case ButtonFrame = 'button_frame';
    case Rendering = 'rendering';
    case Failed = 'failed';
}
