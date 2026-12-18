<?php

namespace App\Calendar;

use Carbon\CarbonImmutable;

/*
 * A birthday from config.yaml or from the contacts (App\Calendar\Actions\GatherBirthdaysAction).
 * The birth year is optional. `family` marks someone who lives in the house. Someone born on
 * 29 February has the birthday on 28 February in other years.
 */
class Birthday
{
    public function __construct(
        public string $name,
        public int $month,
        public int $day,
        public ?int $year = null,
        public bool $family = false,
    ) {}

    /** @param array{name: string, date: string, family?: bool} $birthday */
    public static function fromConfig(array $birthday): self
    {
        $parts = array_map(intval(...), explode('-', $birthday['date']));

        $family = ($birthday['family'] ?? false) === true;

        return count($parts) === 3
            ? new self($birthday['name'], $parts[1], $parts[2], $parts[0], $family)
            : new self($birthday['name'], $parts[0], $parts[1], family: $family);
    }

    public function fallsOn(CarbonImmutable $date): bool
    {
        if ($this->month === 2 && $this->day === 29 && ! $date->isLeapYear()) {
            return $date->month === 2 && $date->day === 28;
        }

        return $date->month === $this->month && $date->day === $this->day;
    }

    /*
     * Two birthdays with the same key are the same person: the same name, trimmed and without
     * regard to case, on the same month and day.
     */
    public function key(): string
    {
        return mb_strtolower(trim($this->name))."|{$this->month}-{$this->day}";
    }
}
