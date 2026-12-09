<?php

namespace App\Garbage\Actions;

use App\Garbage\GarbageSchedule;
use App\HomeAssistant\HomeAssistantException;
use App\HomeAssistant\HomeAssistantGarbage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/*
 * The garbage collections for a device frame. A refresh asks Home Assistant at most once per
 * hour, because the dates change a few times a year, and keeps the answer. When Home Assistant
 * fails, the last good schedule stays in use while it is younger than
 * `garbage.max_age_minutes` (two days): it holds two weeks of dates, so it stays right unless a
 * collection moves in the meantime. After that, or when `garbage.entity` changed, the frame
 * has no schedule and Afval does not appear.
 */
class GatherGarbageAction
{
    public function __construct(protected HomeAssistantGarbage $source) {}

    public function execute(CarbonImmutable $moment, bool $refresh = false): ?GarbageSchedule
    {
        if ($refresh) {
            $this->refresh();
        }

        $schedule = $this->stored();

        if ($schedule === null || $schedule->entity !== config('frame.garbage.entity')) {
            return null;
        }

        if ($schedule->fetchedAt->addMinutes(config('frame.garbage.max_age_minutes'))->lessThan($moment)) {
            return null;
        }

        return $schedule;
    }

    public function stored(): ?GarbageSchedule
    {
        $stored = Cache::get('garbage:schedule');

        return $stored === null ? null : GarbageSchedule::from(json_decode($stored, true));
    }

    /** @return ?array{message: string, at: string} */
    public function lastError(): ?array
    {
        return Cache::get('garbage:error');
    }

    protected function refresh(): void
    {
        $stored = $this->stored();

        if ($stored !== null && $stored->entity === config('frame.garbage.entity') && $stored->fetchedAt->between(now()->subHour(), now())) {
            return;
        }

        try {
            $schedule = $this->source->schedule(CarbonImmutable::now());
        } catch (HomeAssistantException $exception) {
            Cache::forever('garbage:error', ['message' => $exception->getMessage(), 'at' => now()->toIso8601String()]);

            return;
        }

        Cache::forever('garbage:schedule', $schedule->toJson());
        Cache::forget('garbage:error');
    }
}
