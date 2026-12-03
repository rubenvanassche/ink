<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Rendering\DesignImages;
use Illuminate\View\View;

class PreviewCatalogueController extends Controller
{
    public function show(DesignImages $designImages, RenderCatalogueAction $renderCatalogue): View
    {
        set_time_limit(0);

        return view('preview.catalogue', [
            'rendered' => $renderCatalogue->execute(),
            'designUrl' => $designImages->url('catalogue'),
        ]);
    }
}
