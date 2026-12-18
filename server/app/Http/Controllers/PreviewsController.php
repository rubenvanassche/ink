<?php

namespace App\Http\Controllers;

use App\Contacts\Actions\SyncContactsAction;
use App\DataDisk\ConfigFile;
use App\Device\SlotSchedule;
use App\HomeAssistant\HomeAssistantGarbage;
use App\HomeAssistant\HomeAssistantGroceries;
use App\HomeAssistant\HomeAssistantWeather;
use App\HomeAssistant\StoredAnswer;
use App\Models\Calendar;
use App\Models\ContactBirthday;
use App\Models\DeviceRequest;
use App\Models\PhotoAlbum;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PreviewsController extends Controller
{
    public function index(
        ConfigFile $configFile,
        SlotSchedule $schedule,
        HomeAssistantWeather $weather,
        SyncContactsAction $syncContacts,
        HomeAssistantGroceries $groceries,
        HomeAssistantGarbage $garbage,
    ): View {
        try {
            $lastDeviceRequestAt = DeviceRequest::query()->latest('requested_at')->first()?->requested_at;
            $calendars = Calendar::ofConfig();
            $sources = collect(['Weather' => $weather->stored(), 'Groceries' => $groceries->stored(), 'Garbage' => $garbage->stored()])
                ->map(fn (StoredAnswer $stored) => ['answer' => $stored->last(), 'error' => $stored->lastError()])
                ->all();
            $contacts = collect(config('services.icloud.accounts'))->map(fn (array $account) => [
                'number' => $account['number'],
                'birthdays' => ContactBirthday::query()->where('account', $account['number'])->count(),
                ...$syncContacts->status($account['number']),
            ])->all();
            $photos = PhotoAlbum::configured();
        } catch (QueryException) {
            $lastDeviceRequestAt = false;
            $calendars = null;
            $sources = [];
            $contacts = null;
            $photos = null;
        }

        return view('preview.index', [
            'configFile' => $configFile,
            'schedule' => $schedule,
            'lastDeviceRequestAt' => $lastDeviceRequestAt,
            'renderFailure' => Cache::get('render:failure'),
            'calendars' => $calendars,
            'homeAssistantUrl' => config('services.home_assistant.url'),
            'homeAssistantToken' => filled(config('services.home_assistant.token')),
            'sources' => $sources,
            'contacts' => $contacts,
            'photos' => $photos,
        ]);
    }
}
