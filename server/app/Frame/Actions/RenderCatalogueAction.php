<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;

class RenderCatalogueAction
{
    public function __construct(
        protected Chrome $chrome,
        protected SnapInterfaceToInksAction $snapInterfaceToInks,
        protected WriteInkPreviewAction $writeInkPreview,
    ) {}

    /** @param array<string, string> $options */
    public function execute(array $options = [], bool $fresh = false): RenderedFrame
    {
        $rendered = RenderedFrame::for('catalogue', $options);

        if (! $fresh && $rendered->has('ink.png')) {
            return $rendered;
        }

        $rendered->prepare();

        $started = hrtime(true);

        $this->chrome->screenshot($rendered->path('screen.png'), route('catalogue', ['theme' => 'screen'], false), 1840, 3130);

        $this->chrome->screenshot(
            $rendered->path('interface.png'),
            route('catalogue', ['theme' => 'ink', 'options' => $options], false),
            1840,
            3130,
        );

        $chromeDone = hrtime(true);

        $inks = $this->snapInterfaceToInks->execute($rendered->path('interface.png'));

        $this->writeInkPreview->execute($inks, $rendered->path('ink-adapted.png'), InkPalette::measured()->adaptedToWhite());

        $rendered->writeDetails([
            'options' => $options,
            'chrome_ms' => intdiv($chromeDone - $started, 1_000_000),
            'conversion_ms' => intdiv(hrtime(true) - $chromeDone, 1_000_000),
            'rendered_at' => now()->toIso8601String(),
        ]);

        $this->writeInkPreview->execute($inks, $rendered->path('ink.png'));

        return $rendered;
    }
}
