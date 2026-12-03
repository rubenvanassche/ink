<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Support\Facades\File;

class RenderFrameAction
{
    public function __construct(
        protected ScenarioRepository $scenarios,
        protected Chrome $chrome,
        protected SnapInterfaceToInksAction $snapInterfaceToInks,
        protected DetectPhotoHeightAction $detectPhotoHeight,
        protected DitherPhotoAction $ditherPhoto,
        protected ComposeFrameAction $composeFrame,
        protected PackFrameAction $packFrame,
        protected WriteInkPreviewAction $writeInkPreview,
    ) {}

    /** @param array<string, string> $options */
    public function execute(string $slug, array $options = [], ?string $photo = null, bool $fresh = false): RenderedFrame
    {
        $frame = $this->scenarios->find($slug);

        $photo = $photo === $frame->photo ? null : $photo;

        $rendered = RenderedFrame::for($slug, $options, $photo);

        if (! $fresh && $rendered->has('frame.bin')) {
            return $rendered;
        }

        $rendered->prepare();

        $started = hrtime(true);

        $this->chrome->screenshot(
            $rendered->path('screen.png'),
            route('frames.show', ['scenario' => $slug, 'theme' => 'screen', 'layer' => 'full', 'options' => $options, 'photo' => $photo], false),
            1200,
            1600,
        );

        $this->chrome->screenshot(
            $rendered->path('interface.png'),
            route('frames.show', ['scenario' => $slug, 'theme' => 'ink', 'layer' => 'interface', 'options' => $options], false),
            1200,
            1600,
            transparent: true,
        );

        $chromeDone = hrtime(true);

        $interface = $this->snapInterfaceToInks->execute($rendered->path('interface.png'));

        $photoHeight = $this->detectPhotoHeight->execute($interface);

        $photoLayer = $photoHeight === 0
            ? new InkMap($interface->width, 0, '')
            : $this->ditherPhoto->execute(
                $photo === null ? $frame->photoPath() : resource_path("scenarios/photos/{$photo}"),
                $interface->width,
                $photoHeight,
            );

        $composed = $this->composeFrame->execute($interface, $photoLayer);

        $bytes = $this->packFrame->execute($composed);

        $this->writeInkPreview->execute($composed, $rendered->path('ink.png'));
        $this->writeInkPreview->execute($composed, $rendered->path('ink-adapted.png'), InkPalette::measured()->adaptedToWhite());

        $rendered->writeDetails([
            'scenario' => $slug,
            'options' => $options,
            'photo' => $photo ?? $frame->photo,
            'photo_height' => $photoHeight,
            'frame_bytes' => strlen($bytes),
            'chrome_ms' => intdiv($chromeDone - $started, 1_000_000),
            'conversion_ms' => intdiv(hrtime(true) - $chromeDone, 1_000_000),
            'rendered_at' => now()->toIso8601String(),
        ]);

        File::put($rendered->path('frame.bin'), $bytes);

        return $rendered;
    }
}
