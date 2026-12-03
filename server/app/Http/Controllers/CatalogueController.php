<?php

namespace App\Http\Controllers;

use App\Frame\Data\RenderSettingsData;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogueController extends Controller
{
    public function index(Request $request, ScenarioRepository $scenarios): View
    {
        return view('catalogue.index', [
            'catalogue' => $scenarios->catalogue(),
            'settings' => RenderSettingsData::fromRequest($request),
        ]);
    }
}
