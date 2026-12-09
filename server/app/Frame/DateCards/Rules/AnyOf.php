<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

class AnyOf implements Occasion
{
    /** @var array<int, Occasion> */
    protected array $occasions;

    public function __construct(Occasion ...$occasions)
    {
        $this->occasions = array_values($occasions);
    }

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        foreach ($this->occasions as $occasion) {
            if ($occasion->fallsOn($day, $weather)) {
                return true;
            }
        }

        return false;
    }

    public function description(): string
    {
        if ($this->occasions === []) {
            return 'never';
        }

        return collect($this->occasions)->map(fn (Occasion $occasion) => $occasion->description())->implode(', or ');
    }
}
