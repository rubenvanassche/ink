<?php

namespace App\Frame\Actions;

use App\Frame\DateCards\DateCardSheet;
use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;

/* Renders the date card review page through the real pipeline: Chrome, snapped to the six inks. */
class RenderDateCardSheetAction
{
    public function __construct(
        protected Chrome $chrome,
        protected DateCardSheet $sheet,
        protected SnapInterfaceToInksAction $snapInterfaceToInks,
        protected WriteInkPreviewAction $writeInkPreview,
    ) {}

    public function execute(bool $fresh = false): RenderedFrame
    {
        $rendered = RenderedFrame::for('date-card-sheet');

        if (! $fresh && $rendered->has('ink-adapted.png')) {
            return $rendered;
        }

        $rendered->prepare();

        $started = hrtime(true);

        $this->chrome->screenshot($rendered->path('screen.png'), route('dateCardSheet', ['theme' => 'screen'], false), $this->sheet->width, $this->sheet->height());

        $this->chrome->screenshot($rendered->path('interface.png'), route('dateCardSheet', ['theme' => 'ink'], false), $this->sheet->width, $this->sheet->height());

        $chromeDone = hrtime(true);

        $inks = $this->snapInterfaceToInks->execute($rendered->path('interface.png'));

        $this->writeInkPreview->execute($inks, $rendered->path('ink-adapted.png'), InkPalette::measured()->adaptedToWhite());

        $rendered->writeDetails([
            'width' => $this->sheet->width,
            'height' => $this->sheet->height(),
            'chrome_ms' => intdiv($chromeDone - $started, 1_000_000),
            'conversion_ms' => intdiv(hrtime(true) - $chromeDone, 1_000_000),
            'rendered_at' => now()->toIso8601String(),
        ]);

        return $rendered;
    }
}
