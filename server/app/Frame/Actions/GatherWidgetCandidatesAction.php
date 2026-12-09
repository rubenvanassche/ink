<?php

namespace App\Frame\Actions;

use App\Frame\Data\WidgetCandidateData;
use App\Frame\Widgets\Providers\AirQualityWidget;
use App\Frame\Widgets\Providers\BatteryWidget;
use App\Frame\Widgets\Providers\BirthdayWidget;
use App\Frame\Widgets\Providers\DaylightWidget;
use App\Frame\Widgets\Providers\GarbageWidget;
use App\Frame\Widgets\Providers\GroceriesWidget;
use App\Frame\Widgets\Providers\MoonWidget;
use App\Frame\Widgets\Providers\PollenWidget;
use App\Frame\Widgets\Providers\RainWidget;
use App\Frame\Widgets\Providers\SunWidget;
use App\Frame\Widgets\Providers\TomorrowWidget;
use App\Frame\Widgets\Providers\UvIndexWidget;
use App\Frame\Widgets\Providers\WarningWidget;
use App\Frame\Widgets\Providers\WeatherWidget;
use App\Frame\Widgets\Providers\WindWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetProvider;

/*
 * Asks every widget provider for its candidate.
 */
class GatherWidgetCandidatesAction
{
    /** @var array<int, class-string<WidgetProvider>> */
    protected array $providers = [
        WeatherWidget::class,
        WarningWidget::class,
        RainWidget::class,
        WindWidget::class,
        GarbageWidget::class,
        TomorrowWidget::class,
        UvIndexWidget::class,
        BirthdayWidget::class,
        GroceriesWidget::class,
        AirQualityWidget::class,
        PollenWidget::class,
        SunWidget::class,
        MoonWidget::class,
        DaylightWidget::class,
        BatteryWidget::class,
    ];

    /** @return array<int, WidgetCandidateData> */
    public function execute(WidgetContext $context): array
    {
        return collect($this->providers)
            ->map(fn (string $provider) => app($provider)->candidate($context))
            ->filter()
            ->values()
            ->all();
    }
}
