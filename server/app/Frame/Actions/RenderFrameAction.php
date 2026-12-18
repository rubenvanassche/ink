<?php

namespace App\Frame\Actions;

use App\Frame\Data\FrameData;
use App\Frame\Inks\InkMap;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Photos\Crop\FramePhotoCrops;
use App\Photos\FramePhoto;
use Illuminate\Support\Facades\File;

/* docs/ARCHITECTURE.md, "Rendering": Chrome draws the interface, the photo is dithered below it. */
class RenderFrameAction
{
    public function __construct(
        protected Chrome $chrome,
        protected SnapInterfaceToInksAction $snapInterfaceToInks,
        protected DitherPhotoWithCacheAction $ditherPhoto,
        protected ComposeFrameAction $composeFrame,
        protected PackFrameAction $packFrame,
        protected WriteInkPreviewAction $writeInkPreview,
        protected FramePhotoCrops $photoCrops,
    ) {}

    public function execute(FrameData $frame, RenderedFrame $into, bool $fresh = false): RenderedFrame
    {
        if (! $fresh && $into->has('frame.bin') && $into->matchesSnapshot($frame)) {
            return $into;
        }

        $into->prepare();
        $into->writeSnapshot($frame);

        $started = hrtime(true);

        $this->chrome->screenshot(
            $into->path('interface.png'),
            route('snapshots.show', ['path' => $into->directory, 'theme' => 'ink', 'layer' => 'interface'], false),
            1200,
            1600,
            transparent: true,
        );

        $chromeDone = hrtime(true);

        $interface = $this->snapInterfaceToInks->execute($into->path('interface.png'));

        $photoHeight = $this->photoHeight($interface);

        $photoCrop = $photoHeight === 0 ? null : $this->photoCrops->forPhoto($frame->photo, $interface->width, $photoHeight);

        $photoLayer = $photoCrop === null
            ? new InkMap($interface->width, 0, '')
            : $this->ditherPhoto->execute(
                FramePhoto::pathOf($frame->photo),
                $interface->width,
                $photoHeight,
                $photoCrop->rectangle(),
                $this->photoCrops->keptFaces($frame->photo, $photoCrop),
            );

        $composed = $this->composeFrame->execute($interface, $photoLayer);

        $bytes = $this->packFrame->execute($composed);

        $this->writeInkPreview->execute($composed, $into->path('ink-adapted.png'));

        $into->writeDetails([
            'photo' => $frame->photo,
            'photo_crop' => $photoCrop?->rectangle(),
            'chrome_ms' => intdiv($chromeDone - $started, 1_000_000),
            'conversion_ms' => intdiv(hrtime(true) - $chromeDone, 1_000_000),
            'rendered_at' => now()->toIso8601String(),
        ]);

        File::put($into->path('frame.bin'), $bytes);

        return $into;
    }

    /*
     * The photo fills the top of the frame: every row from the top in which the interface
     * leaves at least one pixel transparent. The band may leave the photo visible next to it.
     */
    private function photoHeight(InkMap $interface): int
    {
        $rows = 0;

        while ($rows < $interface->height && str_contains(substr($interface->pixels, $rows * $interface->width, $interface->width), "\xFF")) {
            $rows++;
        }

        return $rows;
    }
}
