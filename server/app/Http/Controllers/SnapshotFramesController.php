<?php

namespace App\Http\Controllers;

use App\Frame\Data\RenderSettingsData;
use App\Frame\Rendering\RenderedFrame;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
 * The page Chrome renders for a frame from live data: the snapshot stored in the render folder.
 */
class SnapshotFramesController extends Controller
{
    public function show(Request $request, string $path): View
    {
        $frame = (new RenderedFrame($path))->snapshot();

        abort_if($frame === null, 404, "No snapshot in {$path}.");

        $settings = RenderSettingsData::fromRequest($request);

        $frame->updatedAt = $settings->updatedAt ?? $frame->updatedAt;

        return view('frame.show', [
            'frame' => $frame,
            'settings' => $settings,
            'photoUrl' => route('scenarioPhotos.show', ['path' => $settings->photo ?? $frame->photo]),
        ]);
    }
}
