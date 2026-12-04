<?php

use App\DataDisk\ConfigFileStatus;
use Illuminate\Console\Events\CommandStarting;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

it('applies config.yaml when a command starts, so the scheduler sees every change', function () {
    writeConfigFile("schedule:\n  first_hour: 6\n");

    event(new CommandStarting('render-device-frame', new ArrayInput([]), new NullOutput));

    expect(config('frame.schedule.first_hour'))->toBe(6)
        ->and(app(ConfigFileStatus::class)->isValid())->toBeTrue();

    writeConfigFile("schedule:\n  first_hour: 8\n");

    event(new CommandStarting('render-device-frame', new ArrayInput([]), new NullOutput));

    expect(config('frame.schedule.first_hour'))->toBe(8);
});
