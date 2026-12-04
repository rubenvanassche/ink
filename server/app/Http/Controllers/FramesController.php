<?php

namespace App\Http\Controllers;

use App\Frame\Data\RenderSettingsData;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FramesController extends Controller
{
    public function show(Request $request, ScenarioRepository $scenarios, string $scenario): View
    {
        $frame = $scenarios->find($scenario);

        $settings = RenderSettingsData::fromRequest($request);

        $frame->updatedAt = $settings->updatedAt ?? $frame->updatedAt;

        return view('frame.show', [
            'frame' => $frame,
            'settings' => $settings,
            'photoUrl' => route('scenarioPhotos.show', ['path' => $settings->photo ?? $frame->photo]),
        ]);
    }
}
