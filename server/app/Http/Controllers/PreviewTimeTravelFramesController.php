<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderFrameAction;
use App\Http\Requests\TimeTravelRequest;
use App\Preview\TimeTravel\GatherTimeTravelFrameAction;
use App\Preview\TimeTravel\TimeTravelTimeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;

/*
 * The picture of a time travel moment. A replayed device frame has its own picture. Any other
 * moment renders when the picture is missing or its data changed, one request at a time per
 * moment. Either way the browser is sent to the file.
 */
class PreviewTimeTravelFramesController extends Controller
{
    public function show(
        TimeTravelRequest $request,
        TimeTravelTimeline $timeline,
        GatherTimeTravelFrameAction $gatherFrame,
        RenderFrameAction $renderFrame,
    ): RedirectResponse {
        $travel = $gatherFrame->execute($request->moment($timeline));

        if ($travel->storedPictureUrl() !== null) {
            return redirect()->to($travel->storedPictureUrl());
        }

        $folder = $travel->renderFolder();

        set_time_limit(0);

        Cache::lock("render:{$folder->directory}", 300)->block(120, fn () => $renderFrame->execute($travel->frame, $folder));

        return redirect()->to($folder->url('ink-adapted.png'));
    }
}
