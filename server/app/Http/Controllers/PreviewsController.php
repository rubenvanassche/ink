<?php

namespace App\Http\Controllers;

use App\DataDisk\Actions\GatherDataDiskStatusAction;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\View\View;

class PreviewsController extends Controller
{
    public function index(ScenarioRepository $scenarios, GatherDataDiskStatusAction $gatherDataDiskStatus): View
    {
        return view('preview.index', [
            'slugs' => $scenarios->slugs(),
            'status' => $gatherDataDiskStatus->execute(),
        ]);
    }
}
