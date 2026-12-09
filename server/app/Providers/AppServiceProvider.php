<?php

namespace App\Providers;

use App\Astronomy\Sun;
use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\ConfigFile;
use App\HomeAssistant\HomeAssistantException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Sun::class, fn () => Sun::fromConfig());

        $this->app->singleton(ApplyConfigFileAction::class);

        $this->app->singleton(ConfigFile::class, fn () => $this->app->make(ApplyConfigFileAction::class)->execute());
    }

    public function boot(): void
    {
        /*
         * Home Assistant's REST API. A request is tried once: every caller runs on a schedule and
         * tries again on the next run.
         */
        Http::macro('homeAssistant', function () {
            if (blank(config('services.home_assistant.url')) || blank(config('services.home_assistant.token'))) {
                throw new HomeAssistantException('HOME_ASSISTANT_URL and HOME_ASSISTANT_TOKEN must be set in the environment of the web and scheduler services.');
            }

            return Http::baseUrl(rtrim(config('services.home_assistant.url'), '/'))
                ->withToken(config('services.home_assistant.token'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(config('services.home_assistant.timeout'))
                ->throw();
        });

        /*
         * PHP starts fresh for every request and command (FrankenPHP in classic mode), so an edit
         * of config.yaml applies to the next one. Tests apply their own file, and the config
         * cache must hold the built in defaults only.
         */
        if ($this->app->runningUnitTests() || $this->app->runningConsoleCommand('config:cache', 'optimize')) {
            return;
        }

        $this->app->make(ConfigFile::class);
    }
}
