<?php

namespace App\Http\Controllers;

use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\View\View;

class PreviewsController extends Controller
{
    public function index(ScenarioRepository $scenarios): View
    {
        return view('preview.index', [
            'slugs' => $scenarios->slugs(),
        ]);
    }
}
