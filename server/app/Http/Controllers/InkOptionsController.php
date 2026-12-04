<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\RenderOutput;
use Illuminate\View\View;

class InkOptionsController extends Controller
{
    public function index(RenderFrameAction $renderFrame, RenderCatalogueAction $renderCatalogue): View
    {
        set_time_limit(0);

        $options = collect(config('frame.ink_theme.options'))->map(function (array $definition, string $key) use ($renderFrame, $renderCatalogue) {
            $scenario = $definition['preview']['scenario'];

            $choices = collect($definition['choices'])->map(fn (string $label, string $choice) => [
                'label' => $label,
                'isDefault' => $choice === $definition['default'],
                'rendered' => $scenario === 'catalogue'
                    ? $renderCatalogue->execute([$key => $choice], outputs: RenderOutput::forOptions())
                    : $renderFrame->execute($scenario, [$key => $choice], outputs: RenderOutput::forOptions()),
                'frames' => collect($definition['preview']['frames'] ?? [])
                    ->mapWithKeys(fn (string $slug) => [$slug => $renderFrame->execute($slug, [$key => $choice], outputs: RenderOutput::forOptions())])
                    ->all(),
                'sections' => collect($definition['preview']['sections'] ?? [])
                    ->map(fn (array $section) => [
                        'rendered' => $section['scenario'] === 'catalogue'
                            ? $renderCatalogue->execute([$key => $choice], outputs: RenderOutput::forOptions())
                            : $renderFrame->execute($section['scenario'], [$key => $choice], outputs: RenderOutput::forOptions()),
                        'crops' => $section['crops'],
                        'pageSize' => $section['scenario'] === 'catalogue' ? [1840, 3130] : [1200, 1600],
                    ])
                    ->all(),
            ]);

            return [
                'label' => $definition['label'],
                'scenario' => $scenario,
                'crops' => $definition['preview']['crops'] ?? [$definition['preview']['crop']],
                'zoom' => $definition['preview']['zoom'] ?? 2,
                'pageSize' => $scenario === 'catalogue' ? [1840, 3130] : [1200, 1600],
                'choices' => $choices,
            ];
        });

        return view('preview.options', [
            'options' => $options,
        ]);
    }
}
