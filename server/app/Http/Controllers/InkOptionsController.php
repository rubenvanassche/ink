<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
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
                    ? $renderCatalogue->execute([$key => $choice])
                    : $renderFrame->execute($scenario, [$key => $choice]),
            ]);

            return [
                'label' => $definition['label'],
                'scenario' => $scenario,
                'crops' => $definition['preview']['crops'] ?? [$definition['preview']['crop']],
                'pageSize' => $scenario === 'catalogue' ? [1840, 3130] : [1200, 1600],
                'choices' => $choices,
            ];
        });

        return view('preview.options', [
            'options' => $options,
        ]);
    }
}
