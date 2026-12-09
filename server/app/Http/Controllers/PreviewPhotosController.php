<?php

namespace App\Http\Controllers;

use App\Photos\Crop\FramePhotoCrops;
use App\Photos\FramePhoto;
use App\Photos\FramePhotos;
use Illuminate\View\View;

class PreviewPhotosController extends Controller
{
    public function index(FramePhotos $framePhotos, FramePhotoCrops $crops): View
    {
        $albumPhotos = $framePhotos->album();

        $photos = $albumPhotos === [] ? $framePhotos->samples() : $albumPhotos;

        return view('preview.photos', [
            'photos' => array_map(fn (FramePhoto $photo) => ['photo' => $photo, 'crop' => $crops->crop($photo)], $photos),
            'samples' => $albumPhotos === [],
        ]);
    }
}
