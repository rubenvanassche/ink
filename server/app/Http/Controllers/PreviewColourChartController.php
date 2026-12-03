<?php

namespace App\Http\Controllers;

use App\Frame\Actions\RenderColourChartAction;
use Illuminate\View\View;

class PreviewColourChartController extends Controller
{
    public function show(RenderColourChartAction $renderColourChart): View
    {
        set_time_limit(0);

        return view('preview.colour-chart', [
            'rendered' => $renderColourChart->execute(),
        ]);
    }
}
