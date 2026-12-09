<?php

namespace App\Http\Controllers;

use App\Calendar\Actions\GatherCalendarStatusAction;
use App\DataDisk\Actions\GatherDataDiskStatusAction;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Database\QueryException;
use Illuminate\View\View;

class PreviewsController extends Controller
{
    public function index(
        ScenarioRepository $scenarios,
        GatherDataDiskStatusAction $gatherDataDiskStatus,
        GatherCalendarStatusAction $gatherCalendarStatus,
    ): View {
        $status = $gatherDataDiskStatus->execute();

        try {
            $calendars = $gatherCalendarStatus->execute();
        } catch (QueryException) {
            $calendars = null;
        }

        return view('preview.index', [
            'slugs' => $scenarios->slugs(),
            'status' => $status,
            'calendars' => $calendars,
            'homeAssistantUrl' => config('services.home_assistant.url'),
            'homeAssistantToken' => filled(config('services.home_assistant.token')),
        ]);
    }
}
