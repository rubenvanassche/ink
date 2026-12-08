<?php

namespace App\Device\Actions;

use App\Frame\Rendering\RenderedFrame;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ReadDeviceFrameAction
{
    /*
     * A stored frame of the wrong length would make the panel paint garbage, so it counts
     * as no frame at all.
     */
    public function execute(RenderedFrame $frame): string
    {
        $bytes = Storage::disk('frames')->get("{$frame->directory}/frame.bin");

        if (strlen($bytes) !== 960_000) {
            throw new RuntimeException("The frame in `{$frame->directory}` has ".strlen($bytes).' bytes instead of 960,000.');
        }

        return $bytes;
    }
}
