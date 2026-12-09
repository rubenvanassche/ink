<?php

namespace App\Http\Controllers;

use App\Calendar\Actions\GatherCalendarStatusAction;
use App\Contacts\Actions\GatherContactsStatusAction;
use App\DataDisk\ConfigFile;
use App\Device\SlotSchedule;
use App\Garbage\Actions\GatherGarbageAction;
use App\Groceries\Actions\GatherGroceriesAction;
use App\Models\DeviceRequest;
use App\Photos\Actions\GatherPhotosStatusAction;
use App\Weather\Actions\GatherWeatherAction;
use Illuminate\Database\QueryException;
use Illuminate\View\View;

class PreviewsController extends Controller
{
    public function index(
        ConfigFile $configFile,
        SlotSchedule $schedule,
        GatherCalendarStatusAction $gatherCalendarStatus,
        GatherWeatherAction $gatherWeather,
        GatherContactsStatusAction $gatherContactsStatus,
        GatherPhotosStatusAction $gatherPhotosStatus,
        GatherGroceriesAction $gatherGroceries,
        GatherGarbageAction $gatherGarbage,
    ): View {
        try {
            $lastDeviceRequestAt = DeviceRequest::query()->latest('requested_at')->first()?->requested_at;
            $calendars = $gatherCalendarStatus->execute();
            $weather = $gatherWeather->stored();
            $weatherError = $gatherWeather->lastError();
            $contacts = $gatherContactsStatus->execute();
            $photos = $gatherPhotosStatus->execute();
            $photosWaitingForCleanup = $gatherPhotosStatus->waitingForCleanup();
            $groceries = $gatherGroceries->stored();
            $groceriesError = $gatherGroceries->lastError();
            $garbage = $gatherGarbage->stored();
            $garbageError = $gatherGarbage->lastError();
        } catch (QueryException) {
            $lastDeviceRequestAt = false;
            $calendars = null;
            $contacts = null;
            $photos = null;
            $photosWaitingForCleanup = 0;
            $weather = null;
            $weatherError = null;
            $groceries = null;
            $groceriesError = null;
            $garbage = null;
            $garbageError = null;
        }

        return view('preview.index', [
            'configFile' => $configFile,
            'schedule' => $schedule,
            'lastDeviceRequestAt' => $lastDeviceRequestAt,
            'calendars' => $calendars,
            'homeAssistantUrl' => config('services.home_assistant.url'),
            'homeAssistantToken' => filled(config('services.home_assistant.token')),
            'weather' => $weather,
            'weatherError' => $weatherError,
            'contacts' => $contacts,
            'photos' => $photos,
            'photosWaitingForCleanup' => $photosWaitingForCleanup,
            'groceries' => $groceries,
            'groceriesError' => $groceriesError,
            'garbage' => $garbage,
            'garbageError' => $garbageError,
        ]);
    }
}
