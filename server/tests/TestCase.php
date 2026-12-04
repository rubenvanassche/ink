<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /*
     * Every request and command applies the config.yaml of the data folder. A test never
     * reads the one of the machine it runs on, so each test gets its own, empty data folder.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $dataPath = sys_get_temp_dir().'/familieframe-test-data-'.Str::random(12);

        config(['frame.data_path' => $dataPath]);

        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dataPath));
    }
}
