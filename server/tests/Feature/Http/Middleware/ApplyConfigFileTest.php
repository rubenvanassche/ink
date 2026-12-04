<?php

use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

it('applies config.yaml before the device endpoint answers', function () {
    fakeFramesDisk();

    $this->app->instance(Chrome::class, new FakeChrome(photoHeight: 40));

    $this->travelTo(brussels('2026-12-04 15:20:00'));

    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('deviceFrames.show'))->assertHeader('X-Sleep-Seconds', '2400');

    writeConfigFile("schedule:\n  interval_minutes: 30\n");

    $this->get(route('deviceFrames.show'))->assertHeader('X-Sleep-Seconds', '600');

    writeConfigFile("battery:\n  cutoff_mv: 3500\n");

    $this->get(route('deviceFrames.show'), ['X-Battery-Mv' => '3400'])->assertHeader('X-Sleep-Seconds', '86400');
});
