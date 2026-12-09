<?php

namespace App\Providers;

use App\Astronomy\Sun;
use App\Contacts\CardDavClient;
use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\ConfigFileStatus;
use App\Device\SlotSchedule;
use App\HomeAssistant\HomeAssistantClient;
use App\HomeAssistant\HomeAssistantWeather;
use App\Weather\WeatherSource;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SlotSchedule::class, fn () => SlotSchedule::fromConfig());

        $this->app->bind(HomeAssistantClient::class, fn () => HomeAssistantClient::fromConfig());

        $this->app->bind(CardDavClient::class, fn () => CardDavClient::fromConfig());

        $this->app->bind(WeatherSource::class, HomeAssistantWeather::class);

        $this->app->bind(Sun::class, fn () => Sun::fromConfig());

        $this->app->singleton(ApplyConfigFileAction::class);

        $this->app->singleton(ConfigFileStatus::class, fn () => $this->app->make(ApplyConfigFileAction::class)->execute());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(CommandStarting::class, function () {
            $this->app->instance(ConfigFileStatus::class, $this->app->make(ApplyConfigFileAction::class)->execute());
        });
    }
}
