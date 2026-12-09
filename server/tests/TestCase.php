<?php

namespace Tests;

use App\Photos\Faces\ChromeFaceDetector;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\FakeFaceDetector;

abstract class TestCase extends BaseTestCase
{
    /*
     * Every request and command applies the config.yaml of the data folder. A test never
     * reads the one of the machine it runs on, so each test gets its own, empty data folder,
     * its own frames disk, no Home Assistant (a test that needs it sets the address and fakes
     * the answers), and a face detector that never asks Chrome.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $dataPath = sys_get_temp_dir().'/familieframe-test-data-'.Str::random(12);

        config(['frame.data_path' => $dataPath]);

        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dataPath));

        Storage::set('photos', Storage::createLocalDriver(['root' => "{$dataPath}/photos"]));

        $framesPath = sys_get_temp_dir().'/familieframe-test-frames-'.Str::random(12);

        Storage::set('frames', Storage::createLocalDriver(['root' => $framesPath, 'throw' => true]));

        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($framesPath));

        config(['services.home_assistant.url' => null]);

        $this->app->instance(ChromeFaceDetector::class, new FakeFaceDetector);

        config(['services.icloud.accounts' => []]);
    }
}
