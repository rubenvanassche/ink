<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;

class RenderCatalogueAction
{
    public function __construct(
        protected Chrome $chrome,
        protected SnapInterfaceToInksAction $snapInterfaceToInks,
        protected WriteInkPreviewAction $writeInkPreview,
    ) {}

    /**
     * @param  array<string, string>  $options
     * @param  ?array<int, RenderOutput>  $outputs  the files the caller needs, every file when null
     */
    public function execute(array $options = [], bool $fresh = false, ?array $outputs = null): RenderedFrame
    {
        $outputs = array_values(array_filter(
            $outputs ?? RenderOutput::cases(),
            fn (RenderOutput $output) => in_array($output, [RenderOutput::Screen, RenderOutput::Ink, RenderOutput::InkAdapted], true),
        ));

        $rendered = RenderedFrame::for('catalogue', $options);

        if (! $fresh && $rendered->hasOutputs($outputs)) {
            return $rendered;
        }

        $rendered->prepare();

        $started = hrtime(true);

        if (in_array(RenderOutput::Screen, $outputs, true)) {
            $this->chrome->screenshot($rendered->path('screen.png'), route('catalogue', ['theme' => 'screen'], false), 1840, 1600, fullPage: true);
        }

        $this->chrome->screenshot(
            $rendered->path('interface.png'),
            route('catalogue', ['theme' => 'ink', 'options' => $options], false),
            1840,
            1600,
            fullPage: true,
        );

        $chromeDone = hrtime(true);

        $inks = $this->snapInterfaceToInks->execute($rendered->path('interface.png'));

        if (in_array(RenderOutput::InkAdapted, $outputs, true)) {
            $this->writeInkPreview->execute($inks, $rendered->path('ink-adapted.png'), InkPalette::measured()->adaptedToWhite());
        }

        if (in_array(RenderOutput::Ink, $outputs, true)) {
            $this->writeInkPreview->execute($inks, $rendered->path('ink.png'));
        }

        $rendered->writeDetails([
            'options' => $options,
            'outputs' => array_map(fn (RenderOutput $output) => $output->value, $outputs),
            'chrome_ms' => intdiv($chromeDone - $started, 1_000_000),
            'conversion_ms' => intdiv(hrtime(true) - $chromeDone, 1_000_000),
            'rendered_at' => now()->toIso8601String(),
        ]);

        return $rendered;
    }
}
