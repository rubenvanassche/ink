<?php

namespace App\Http\Controllers;

use App\Frame\Actions\ChooseDateCardAction;
use App\Frame\Data\RenderSettingsData;
use App\Frame\DateCards\DateCardChoice;
use App\Frame\DateCards\WeatherSample;
use App\Http\Requests\DateCardYearRequest;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/*
 * The cards of the year page, as real cards in the frame's own stylesheet. The page in
 * /preview/year shows this in a frame. Nothing is stored: these are the rules, not the cards
 * the device showed.
 */
class DateCardYearController extends Controller
{
    public function show(DateCardYearRequest $request, ChooseDateCardAction $chooseDateCard): View
    {
        $started = microtime(true);

        $weather = $request->weather()?->forecast();

        $first = CarbonImmutable::create($request->year(), 1, 1, 0, 0, 0, config('frame.schedule.timezone'));

        $choices = collect($first->daysUntil($first->endOfYear()))
            ->map(fn (CarbonImmutable $day) => $chooseDateCard->execute($day, $weather));

        $day = $request->day();

        return view('date-card-year.show', [
            'settings' => RenderSettingsData::fromRequest($request),
            'choices' => $choices,
            'onlySpecial' => $request->onlySpecial(),
            'fullScale' => $request->fullScale(),
            'day' => $day === null ? [] : [
                'Without weather' => $chooseDateCard->execute($day),
                ...collect(WeatherSample::cases())->mapWithKeys(fn (WeatherSample $sample) => [$sample->label() => $chooseDateCard->execute($day, $sample->forecast())])->all(),
            ],
            'links' => $request->choices(),
            'rulesMs' => (int) round((microtime(true) - $started) * 1000),
            'special' => $choices->filter(fn (DateCardChoice $choice) => $choice->winner() !== null)->count(),
        ]);
    }
}
