<?php

namespace App\Providers;

use App\Astronomy\Sun;
use App\Contacts\CardDavClient;
use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\ConfigFile;
use App\HomeAssistant\HomeAssistantClient;
use App\HomeAssistant\HomeAssistantWeather;
use App\Photos\Faces\ChromeFaceDetector;
use App\Photos\Faces\FaceDetector;
use App\Photos\ICloudSharedAlbum;
use App\Photos\SharedAlbumReader;
use App\Weather\WeatherSource;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(HomeAssistantClient::class, fn () => HomeAssistantClient::fromConfig());

        $this->app->bind(CardDavClient::class, fn () => CardDavClient::fromConfig());

        $this->app->bind(WeatherSource::class, HomeAssistantWeather::class);

        $this->app->bind(SharedAlbumReader::class, fn () => ICloudSharedAlbum::fromConfig());

        $this->app->bind(FaceDetector::class, ChromeFaceDetector::class);

        $this->app->bind(Sun::class, fn () => Sun::fromConfig());

        $this->app->singleton(ApplyConfigFileAction::class);

        $this->app->singleton(ConfigFile::class, fn () => $this->app->make(ApplyConfigFileAction::class)->execute());
    }

    public function boot(): void
    {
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
