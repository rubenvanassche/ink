<?php

namespace App\Http\Controllers;

use App\Frame\Actions\DitherPhotoAction;
use App\Photos\Actions\RenderPhotoCropAction;
use App\Photos\Actions\ReviewFramePhotosAction;
use App\Photos\FramePhotos;
use App\Photos\PhotoReview;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/*
 * Every photo the frame chooses from, with its faces, its crop, the crop as it goes to the
 * frame, why it is skipped, when a device frame last showed it and the "never show" button.
 * `?photo_tuning=careful` dithers the crops with another photo tuning, to compare them.
 */
class PreviewPhotosController extends Controller
{
    public function index(Request $request, FramePhotos $framePhotos, ReviewFramePhotosAction $reviewFramePhotos, RenderPhotoCropAction $renderPhotoCrop): View
    {
        set_time_limit(0);

        $tuning = $request->validate([
            'photo_tuning' => ['nullable', 'string', Rule::in(DitherPhotoAction::tunings())],
        ])['photo_tuning'] ?? config('frame.ink_theme.options.photo_tuning.default');

        $albumPhotos = $framePhotos->albumFramePhotos();

        $reviews = $reviewFramePhotos->execute($albumPhotos === [] ? $framePhotos->samples() : $albumPhotos);

        return view('preview.photos', [
            'reviews' => $reviews,
            'samples' => $albumPhotos === [],
            'crops' => array_map(fn (PhotoReview $review) => $renderPhotoCrop->execute($review->photo, $review->crop, $tuning), $reviews),
            'tuning' => $tuning,
            'tunings' => config('frame.ink_theme.options.photo_tuning.choices'),
            'timezone' => config('frame.schedule.timezone'),
        ]);
    }
}
