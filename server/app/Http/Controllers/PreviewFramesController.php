<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderFrameAction;
use App\Frame\Rendering\DesignImages;
use App\Frame\Rendering\SamplePhotos;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PreviewFramesController extends Controller
{
    public function show(
        Request $request,
        ScenarioRepository $scenarios,
        SamplePhotos $samplePhotos,
        DesignImages $designImages,
        RenderFrameAction $renderFrame,
        string $scenario,
    ): View {
        $frame = $scenarios->find($scenario);

        $validated = $request->validate([
            'photo' => ['nullable', 'string', Rule::in($samplePhotos->all())],
        ]);

        $photo = $validated['photo'] ?? $frame->photo;

        set_time_limit(0);

        $rendered = $renderFrame->execute($scenario, photo: $photo);

        return view('preview.frame', [
            'frame' => $frame,
            'photo' => $photo,
            'photos' => $samplePhotos->all(),
            'rendered' => $rendered,
            'designUrl' => $designImages->url($scenario),
        ]);
    }
}
