<?php

namespace App\Calendar;

use Carbon\CarbonImmutable;

/*
 * A birthday from config.yaml. The birth year is optional. Someone born on 29 February has
 * the birthday on 28 February in other years.
 */
class Birthday
{
    public function __construct(
        public string $name,
        public int $month,
        public int $day,
        public ?int $year = null,
    ) {}

    /** @param array{name: string, date: string} $birthday */
    public static function fromConfig(array $birthday): self
    {
        $parts = array_map(intval(...), explode('-', $birthday['date']));

        return count($parts) === 3
            ? new self($birthday['name'], $parts[1], $parts[2], $parts[0])
            : new self($birthday['name'], $parts[0], $parts[1]);
    }

    public function fallsOn(CarbonImmutable $date): bool
    {
        if ($this->month === 2 && $this->day === 29 && ! $date->isLeapYear()) {
            return $date->month === 2 && $date->day === 28;
        }

        return $date->month === $this->month && $date->day === $this->day;
    }
}
