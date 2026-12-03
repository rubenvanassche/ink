<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderPhotoSampleAction;
use App\Frame\Rendering\SamplePhotos;
use Illuminate\View\View;

class PreviewFacesController extends Controller
{
    public function index(SamplePhotos $samplePhotos, RenderPhotoSampleAction $renderPhotoSample): View
    {
        set_time_limit(0);

        $photos = collect($samplePhotos->all())
            ->sortByDesc(fn (string $photo) => str_starts_with($photo, 'people/'))
            ->mapWithKeys(fn (string $photo) => [$photo => $renderPhotoSample->execute($photo)]);

        return view('preview.faces', [
            'photos' => $photos,
        ]);
    }
}
