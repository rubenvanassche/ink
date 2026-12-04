<?php

namespace App\Frame\Actions;

use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderJob;

class RenderJobAction
{
    public function __construct(
        protected RenderFrameAction $renderFrame,
        protected RenderCatalogueAction $renderCatalogue,
        protected RenderColourChartAction $renderColourChart,
        protected RenderPhotoSampleAction $renderPhotoSample,
    ) {}

    public function execute(RenderJob $job, bool $fresh = false): RenderedFrame
    {
        $outputs = $job->outputs ?: null;

        return match ($job->kind) {
            'frame' => $this->renderFrame->execute($job->name, $job->options, fresh: $fresh, outputs: $outputs),
            'catalogue' => $this->renderCatalogue->execute($job->options, $fresh, $outputs),
            'colour-chart' => $this->renderColourChart->execute(fresh: $fresh),
            'photo' => $this->renderPhotoSample->execute($job->name, fresh: $fresh),
        };
    }
}
