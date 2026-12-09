<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/*
 * The page Chrome opens to find faces (DetectFacesAction). It loads the MediaPipe face
 * detector from this app and offers `window.detectFaces(url)` once it is ready.
 */
class FaceDetectionController extends Controller
{
    public function show(): View
    {
        return view('face-detection.show');
    }
}
