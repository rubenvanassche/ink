<?php

namespace App\Frame\Actions;

use App\Frame\Icons\IconSheet;
use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;

class RenderIconSheetAction
{
    public function __construct(
        protected Chrome $chrome,
        protected IconSheet $sheet,
        protected SnapInterfaceToInksAction $snapInterfaceToInks,
        protected WriteInkPreviewAction $writeInkPreview,
    ) {}

    public function execute(bool $fresh = false): RenderedFrame
    {
        $rendered = RenderedFrame::for('icon-sheet');

        if (! $fresh && $rendered->has('ink-adapted.png')) {
            return $rendered;
        }

        $rendered->prepare();

        $started = hrtime(true);

        $height = $this->sheet->height($this->sheet->groups());

        $this->chrome->screenshot($rendered->path('interface.png'), route('iconSheet', ['theme' => 'ink'], false), $this->sheet->width, $height);

        $chromeDone = hrtime(true);

        $inks = $this->snapInterfaceToInks->execute($rendered->path('interface.png'));

        $this->writeInkPreview->execute($inks, $rendered->path('ink-adapted.png'), InkPalette::measured()->adaptedToWhite());

        $rendered->writeDetails([
            'width' => $this->sheet->width,
            'height' => $height,
            'chrome_ms' => intdiv($chromeDone - $started, 1_000_000),
            'conversion_ms' => intdiv(hrtime(true) - $chromeDone, 1_000_000),
            'rendered_at' => now()->toIso8601String(),
        ]);

        return $rendered;
    }
}
