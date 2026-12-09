<?php

namespace App\Http\Requests;

use App\Preview\TimeTravel\TimeTravelTimeline;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/*
 * The moment of the time travel page: `date` and `time` (`15:00`, or `14:24:06` for a button
 * press). `hour` is the older form of the time and still works. Without a date and a time the
 * page shows the moment whose picture the panel shows now.
 */
class TimeTravelRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i,H:i:s'],
            'hour' => ['nullable', 'integer', 'between:0,23'],
        ];
    }

    public function moment(TimeTravelTimeline $timeline): CarbonImmutable
    {
        $now = $timeline->now();

        $date = $this->validated('date');
        $time = $this->validated('time') ?? $this->hour();

        if ($date === null && $time === null) {
            return $timeline->atOrBefore($now)->at;
        }

        return CarbonImmutable::parse(($date ?? $now->format('Y-m-d')).' '.($time ?? $now->format('H:00')), $now->timezone);
    }

    protected function hour(): ?string
    {
        $hour = $this->validated('hour');

        return $hour === null ? null : sprintf('%02d:00', $hour);
    }
}
