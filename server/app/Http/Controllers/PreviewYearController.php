<?php

namespace App\Http\Controllers;

use App\Frame\DateCards\DateCardRules;
use App\Frame\DateCards\WeatherSample;
use App\Http\Requests\DateCardYearRequest;
use Illuminate\View\View;

class PreviewYearController extends Controller
{
    public function show(DateCardYearRequest $request, DateCardRules $rules): View
    {
        return view('preview.year', [
            'year' => $request->year(),
            'weather' => $request->weather(),
            'samples' => WeatherSample::cases(),
            'onlySpecial' => $request->onlySpecial(),
            'fullScale' => $request->fullScale(),
            'day' => $request->day(),
            'choices' => $request->choices(),
            'rules' => $rules->all(),
        ]);
    }
}
