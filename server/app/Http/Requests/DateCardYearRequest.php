<?php

namespace App\Http\Requests;

use App\Frame\DateCards\WeatherSample;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/*
 * What the year page shows: a year, optionally with one weather for every day, as a grid of
 * every day or only the special days, or one day with every weather.
 */
class DateCardYearRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'between:2000,2099'],
            'weather' => ['nullable', Rule::enum(WeatherSample::class)],
            'show' => ['nullable', 'in:all,special'],
            'scale' => ['nullable', 'in:half,full'],
            'day' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function year(): int
    {
        return (int) ($this->validated('year') ?? CarbonImmutable::now(config('frame.schedule.timezone'))->year);
    }

    public function weather(): ?WeatherSample
    {
        return WeatherSample::tryFrom($this->validated('weather') ?? '');
    }

    public function onlySpecial(): bool
    {
        return $this->validated('show') === 'special';
    }

    public function fullScale(): bool
    {
        return $this->validated('scale') === 'full';
    }

    public function day(): ?CarbonImmutable
    {
        $day = $this->validated('day');

        return $day === null ? null : CarbonImmutable::parse($day, config('frame.schedule.timezone'));
    }

    /** @return array<string, string|int> the choices, for links between the year page and its sheet */
    public function choices(): array
    {
        return array_filter([
            'year' => $this->year(),
            'weather' => $this->weather()?->value,
            'show' => $this->validated('show'),
            'scale' => $this->validated('scale'),
            'day' => $this->validated('day'),
        ], fn (mixed $value) => $value !== null);
    }
}
