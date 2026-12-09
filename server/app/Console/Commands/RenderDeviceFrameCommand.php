<?php

namespace App\Console\Commands;

use App\Device\Actions\RenderDeviceFrameAction;
use App\Device\SlotSchedule;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use App\Frame\Widgets\BandSituations;
use App\Weather\FakeWeatherSource;
use App\Weather\WeatherSource;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RenderDeviceFrameCommand extends Command
{
    protected $signature = 'render-device-frame
        {slot? : `next` for the next slot, or a local time such as "2026-12-04 15:00". Without it, the next slot when it starts within 5 minutes}
        {--fresh : Render again even when the frame exists}
        {--weather= : Use the weather of an invented situation of the band preview (such as `storm`) instead of Home Assistant, for a test}';

    protected $description = 'Render the device frame of a slot ahead of time, so the endpoint serves it at once';

    public function handle(SlotSchedule $schedule, BandSituations $situations): int
    {
        $now = CarbonImmutable::now($schedule->timezone);

        if ($this->option('weather') !== null) {
            $situation = $situations->find($this->option('weather'));

            if ($situation === null) {
                $this->error('Unknown situation `'.$this->option('weather').'`. Known: '.implode(', ', array_keys($situations->all())).'.');

                return self::FAILURE;
            }

            $this->warn("Using the invented weather of `{$situation->slug}` instead of Home Assistant.");

            app()->instance(WeatherSource::class, new FakeWeatherSource($situation->weather));

            $kept = Cache::get('weather:report');

            Cache::forget('weather:report');

            try {
                return $this->render($schedule, $now, app(RenderDeviceFrameAction::class));
            } finally {
                $kept === null ? Cache::forget('weather:report') : Cache::forever('weather:report', $kept);
            }
        }

        return $this->render($schedule, $now, app(RenderDeviceFrameAction::class));
    }

    protected function render(SlotSchedule $schedule, CarbonImmutable $now, RenderDeviceFrameAction $renderDeviceFrame): int
    {
        $slot = $this->slot($schedule, $now);

        if ($slot === null) {
            return self::FAILURE;
        }

        if ($this->argument('slot') === null && $now->diffInSeconds($slot) > 5 * 60) {
            $this->comment("The next slot {$slot->format('Y-m-d H:i')} is more than 5 minutes away, nothing to render.");

            return self::SUCCESS;
        }

        $existing = RenderedFrame::forDeviceSlot($slot);

        if (! $this->option('fresh') && $existing->has(RenderOutput::Frame->value)) {
            $this->comment("The frame for slot {$slot->format('Y-m-d H:i')} is already in {$existing->directory}.");

            return self::SUCCESS;
        }

        $this->info("Rendering the frame for slot {$slot->format('Y-m-d H:i')}...");

        $started = microtime(true);

        try {
            $rendered = $renderDeviceFrame->execute($slot, fresh: (bool) $this->option('fresh'));
        } catch (Throwable $exception) {
            report($exception);

            $this->error("Rendering failed: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $seconds = round(microtime(true) - $started, 1);
        $details = $rendered->details();

        $this->comment("Frame ready in {$rendered->directory} ({$details['scenario']}, {$details['photo']}) after {$seconds} s.");

        return self::SUCCESS;
    }

    protected function slot(SlotSchedule $schedule, CarbonImmutable $now): ?CarbonImmutable
    {
        $argument = $this->argument('slot');

        if ($argument === null || $argument === 'next') {
            return $schedule->nextSlotAfter($now);
        }

        try {
            $slot = CarbonImmutable::parse($argument, $schedule->timezone);
        } catch (Throwable) {
            $this->error("`{$argument}` is not a time.");

            return null;
        }

        $isSlot = $schedule->slotsOn($slot)->contains(fn (CarbonImmutable $candidate) => $candidate->equalTo($slot));

        if (! $isSlot) {
            $this->error("{$slot->format('Y-m-d H:i')} is not a slot of the schedule.");

            return null;
        }

        return $slot;
    }
}
