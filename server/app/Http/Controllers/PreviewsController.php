<?php

namespace App\Http\Controllers;

use App\Calendar\Actions\GatherCalendarStatusAction;
use App\Contacts\Actions\GatherContactsStatusAction;
use App\DataDisk\Actions\GatherDataDiskStatusAction;
use App\Frame\Scenarios\ScenarioRepository;
use App\Weather\Actions\GatherWeatherAction;
use Illuminate\Database\QueryException;
use Illuminate\View\View;

class PreviewsController extends Controller
{
    public function index(
        ScenarioRepository $scenarios,
        GatherDataDiskStatusAction $gatherDataDiskStatus,
        GatherCalendarStatusAction $gatherCalendarStatus,
        GatherWeatherAction $gatherWeather,
        GatherContactsStatusAction $gatherContactsStatus,
    ): View {
        $status = $gatherDataDiskStatus->execute();

        try {
            $calendars = $gatherCalendarStatus->execute();
            $weather = $gatherWeather->stored();
            $weatherError = $gatherWeather->lastError();
            $contacts = $gatherContactsStatus->execute();
        } catch (QueryException) {
            $calendars = null;
            $contacts = null;
            $weather = null;
            $weatherError = null;
        }

        return view('preview.index', [
            'slugs' => $scenarios->slugs(),
            'status' => $status,
            'calendars' => $calendars,
            'homeAssistantUrl' => config('services.home_assistant.url'),
            'homeAssistantToken' => filled(config('services.home_assistant.token')),
            'weather' => $weather,
            'weatherError' => $weatherError,
            'contacts' => $contacts,
        ]);
    }
}
