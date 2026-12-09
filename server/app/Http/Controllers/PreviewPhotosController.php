<?php

namespace App\Http\Controllers;

use App\Photos\Actions\RenderPhotoCropAction;
use App\Photos\Actions\ReviewFramePhotosAction;
use App\Photos\FramePhotos;
use App\Photos\PhotoReview;
use Illuminate\View\View;

/*
 * Every photo the frame chooses from, with its faces, its crop, the crop as it goes to the
 * frame, why it is skipped, when a device frame last showed it and the "never show" button.
 */
class PreviewPhotosController extends Controller
{
    public function index(FramePhotos $framePhotos, ReviewFramePhotosAction $reviewFramePhotos, RenderPhotoCropAction $renderPhotoCrop): View
    {
        set_time_limit(0);

        $albumPhotos = $framePhotos->albumFramePhotos();

        $reviews = $reviewFramePhotos->execute($albumPhotos === [] ? $framePhotos->samples() : $albumPhotos);

        return view('preview.photos', [
            'reviews' => $reviews,
            'samples' => $albumPhotos === [],
            'crops' => array_map(fn (PhotoReview $review) => $renderPhotoCrop->execute($review->photo, $review->crop), $reviews),
            'timezone' => config('frame.schedule.timezone'),
        ]);
    }
}
