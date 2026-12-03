<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderColourChartAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\SamplePhotos;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RendersController extends Controller
{
    public function store(
        Request $request,
        ScenarioRepository $scenarios,
        SamplePhotos $samplePhotos,
        RenderFrameAction $renderFrame,
        RenderCatalogueAction $renderCatalogue,
        RenderColourChartAction $renderColourChart,
    ): RedirectResponse {
        $validated = $request->validate([
            'scenario' => ['required', 'string', Rule::in([...$scenarios->slugs(), 'catalogue', 'colour-chart'])],
            'photo' => ['nullable', 'string', Rule::in($samplePhotos->all())],
        ]);

        set_time_limit(0);

        if ($validated['scenario'] === 'colour-chart') {
            $renderColourChart->execute(fresh: true);

            return redirect()->route('preview.colourChart.show');
        }

        if ($validated['scenario'] === 'catalogue') {
            $renderCatalogue->execute(fresh: true);

            return redirect()->route('preview.catalogue.show');
        }

        $renderFrame->execute($validated['scenario'], photo: $validated['photo'] ?? null, fresh: true);

        return redirect()->route('preview.frames.show', [
            'scenario' => $validated['scenario'],
            'photo' => $validated['photo'] ?? null,
        ]);
    }
}
