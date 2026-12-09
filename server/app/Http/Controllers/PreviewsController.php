<?php

namespace App\Http\Controllers;

use App\Alerts\AlertConditions;
use App\Alerts\Enums\AlertCondition;
use App\Calendar\Actions\GatherCalendarStatusAction;
use App\Contacts\Actions\GatherContactsStatusAction;
use App\DataDisk\Actions\GatherDataDiskStatusAction;
use App\Frame\Scenarios\ScenarioRepository;
use App\Garbage\Actions\GatherGarbageAction;
use App\Groceries\Actions\GatherGroceriesAction;
use App\Models\Alert;
use App\Photos\Actions\GatherPhotosStatusAction;
use App\Weather\Actions\GatherWeatherAction;
use Carbon\CarbonImmutable;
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
        GatherPhotosStatusAction $gatherPhotosStatus,
        GatherGroceriesAction $gatherGroceries,
        GatherGarbageAction $gatherGarbage,
        AlertConditions $alertConditions,
    ): View {
        $status = $gatherDataDiskStatus->execute();

        try {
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
            $alerts = $this->alerts($alertConditions);
        } catch (QueryException) {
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
            $alerts = null;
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
            'photos' => $photos,
            'photosWaitingForCleanup' => $photosWaitingForCleanup,
            'groceries' => $groceries,
            'groceriesError' => $groceriesError,
            'garbage' => $garbage,
            'garbageError' => $garbageError,
            'alerts' => $alerts,
        ]);
    }

    /**
     * What holds now (worked out for this page, nothing is sent) and the latest alert, per
     * condition.
     *
     * @return array<int, array{condition: AlertCondition, message: ?string, latest: ?Alert}>
     */
    protected function alerts(AlertConditions $alertConditions): array
    {
        return collect(AlertCondition::cases())
            ->map(function (AlertCondition $condition) use ($alertConditions) {
                $latest = Alert::query()->where('condition', $condition)->latest('raised_at')->latest('id')->first();

                return [
                    'condition' => $condition,
                    'message' => $alertConditions->message($condition, CarbonImmutable::now(), raised: $latest !== null && $latest->cleared_at === null),
                    'latest' => $latest,
                ];
            })
            ->all();
    }
}
