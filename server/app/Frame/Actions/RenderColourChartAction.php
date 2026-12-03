<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use Illuminate\Support\Facades\File;

class RenderColourChartAction
{
    public function __construct(
        protected Chrome $chrome,
        protected SnapInterfaceToInksAction $snapInterfaceToInks,
        protected PackFrameAction $packFrame,
        protected WriteInkPreviewAction $writeInkPreview,
    ) {}

    public function execute(bool $fresh = false): RenderedFrame
    {
        $rendered = RenderedFrame::for('colour-chart');

        if (! $fresh && $rendered->has('frame.bin')) {
            return $rendered;
        }

        $rendered->prepare();

        $started = hrtime(true);

        $this->chrome->screenshot($rendered->path('interface.png'), route('colourChart', ['theme' => 'ink'], false), 1200, 1600);

        $chromeDone = hrtime(true);

        $inks = $this->snapInterfaceToInks->execute($rendered->path('interface.png'));

        $bytes = $this->packFrame->execute($inks);

        $this->writeInkPreview->execute($inks, $rendered->path('ink.png'));
        $this->writeInkPreview->execute($inks, $rendered->path('ink-adapted.png'), InkPalette::measured()->adaptedToWhite());

        $rendered->writeDetails([
            'frame_bytes' => strlen($bytes),
            'chrome_ms' => intdiv($chromeDone - $started, 1_000_000),
            'conversion_ms' => intdiv(hrtime(true) - $chromeDone, 1_000_000),
            'rendered_at' => now()->toIso8601String(),
        ]);

        File::put($rendered->path('frame.bin'), $bytes);

        return $rendered;
    }
}
