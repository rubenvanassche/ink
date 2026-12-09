<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderFrameAction;
use App\Http\Requests\TimeTravelRequest;
use App\Preview\TimeTravel\GatherTimeTravelFrameAction;
use App\Preview\TimeTravel\TimeTravelFrame;
use App\Preview\TimeTravel\TimeTravelTimeline;
use App\Preview\TimeTravel\WriteHalfSizePreviewAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;

/*
 * A picture of the frame of a time travel moment. It renders the three pictures of the page in
 * one go when they are missing or their data changed, makes the half size copy a picture asks
 * for, and sends the browser to the file.
 */
class PreviewTimeTravelFramesController extends Controller
{
    public function show(
        TimeTravelRequest $request,
        TimeTravelTimeline $timeline,
        GatherTimeTravelFrameAction $gatherFrame,
        RenderFrameAction $renderFrame,
        WriteHalfSizePreviewAction $writeHalfSizePreview,
    ): RedirectResponse {
        $file = $request->validate([
            'file' => ['required', Rule::in(TimeTravelFrame::files())],
        ])['file'];

        $travel = $gatherFrame->execute($request->moment($timeline));

        set_time_limit(0);

        $rendered = $renderFrame->execute(
            $travel->frame->slug,
            outputs: TimeTravelFrame::outputs(),
            updatedAt: $travel->frame->updatedAt,
            into: $travel->renderFolder(),
            snapshot: $travel->frame,
        );

        $full = TimeTravelFrame::fullFile($file);

        if ($file !== $full && $rendered->has($full) && (! $rendered->has($file) || filemtime($rendered->path($file)) < filemtime($rendered->path($full)))) {
            $writeHalfSizePreview->execute($rendered->path($full), $rendered->path($file));
        }

        return redirect()->to($rendered->url($file));
    }
}
