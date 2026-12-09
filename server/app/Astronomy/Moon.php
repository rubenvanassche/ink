<?php

namespace App\Astronomy;

use Carbon\CarbonImmutable;

/*
 * The moments of new moon, first quarter, full moon and last quarter, from Meeus, Astronomical
 * Algorithms, chapter 49, without the small planetary terms (under half a minute). Accurate to
 * about a minute, so the phase of a local day is only wrong when it falls within a minute of
 * midnight.
 */
class Moon
{
    public function phaseOn(CarbonImmutable $day): MoonPhase
    {
        $start = $day->startOfDay();
        $end = $start->addDay();

        $phases = $this->phasesAround($start);

        foreach ($phases as [$moment, $phase]) {
            if ($moment->greaterThanOrEqualTo($start) && $moment->lessThan($end)) {
                return $phase;
            }
        }

        $previous = collect($phases)->last(fn (array $item) => $item[0]->lessThan($start))[1];

        return in_array($previous, [MoonPhase::NewMoon, MoonPhase::FirstQuarter], true)
            ? MoonPhase::Waxing
            : MoonPhase::Waning;
    }

    /*
     * The next moment of a main phase from `$moment` on.
     */
    public function next(MoonPhase $phase, CarbonImmutable $moment): CarbonImmutable
    {
        return collect($this->phasesAround($moment))
            ->first(fn (array $item) => $item[1] === $phase && $item[0]->greaterThanOrEqualTo($moment))[0];
    }

    /**
     * The main phases from about 40 days before to 40 days after `$moment`, in order, in the
     * timezone of `$moment`.
     *
     * @return array<int, array{CarbonImmutable, MoonPhase}>
     */
    public function phasesAround(CarbonImmutable $moment): array
    {
        $year = $moment->year + ($moment->dayOfYear - 1) / ($moment->isLeapYear() ? 366 : 365);

        $first = (int) floor(($year - 2000) * 12.3685) - 1;

        $phases = [];

        for ($k = $first; $k <= $first + 3; $k++) {
            foreach ([0 => MoonPhase::NewMoon, 1 => MoonPhase::FirstQuarter, 2 => MoonPhase::FullMoon, 3 => MoonPhase::LastQuarter] as $quarter => $phase) {
                $phases[] = [$this->moment($k + $quarter / 4)->setTimezone($moment->timezone), $phase];
            }
        }

        return $phases;
    }

    protected function moment(float $k): CarbonImmutable
    {
        $t = $k / 1236.85;

        $jde = 2451550.09766 + 29.530588861 * $k + 0.00015437 * $t ** 2 - 0.000000150 * $t ** 3 + 0.00000000073 * $t ** 4;

        $e = 1 - 0.002516 * $t - 0.0000074 * $t ** 2;
        $m = deg2rad(2.5534 + 29.10535670 * $k - 0.0000014 * $t ** 2 - 0.00000011 * $t ** 3);
        $mp = deg2rad(201.5643 + 385.81693528 * $k + 0.0107582 * $t ** 2 + 0.00001238 * $t ** 3 - 0.000000058 * $t ** 4);
        $f = deg2rad(160.7108 + 390.67050284 * $k - 0.0016118 * $t ** 2 - 0.00000227 * $t ** 3 + 0.000000011 * $t ** 4);
        $omega = deg2rad(124.7746 - 1.56375588 * $k + 0.0020672 * $t ** 2 + 0.00000215 * $t ** 3);

        $quarter = (int) round(($k - floor($k)) * 4);

        $jde += match ($quarter) {
            0 => $this->newOrFullTerms($e, $m, $mp, $f, $omega, [-0.40720, 0.17241, 0.01608, 0.01039, 0.00739, -0.00514, 0.00208]),
            2 => $this->newOrFullTerms($e, $m, $mp, $f, $omega, [-0.40614, 0.17302, 0.01614, 0.01043, 0.00734, -0.00515, 0.00209]),
            default => $this->quarterTerms($e, $m, $mp, $f, $omega) + ($quarter === 1 ? 1 : -1) * (
                0.00306 - 0.00038 * $e * cos($m) + 0.00026 * cos($mp) - 0.00002 * cos($mp - $m) + 0.00002 * cos($mp + $m) + 0.00002 * cos(2 * $f)
            ),
        };

        $deltaTSeconds = 70;

        return CarbonImmutable::createFromTimestampUTC((int) round(($jde - 2440587.5) * 86400) - $deltaTSeconds);
    }

    /** @param array<int, float> $first */
    protected function newOrFullTerms(float $e, float $m, float $mp, float $f, float $omega, array $first): float
    {
        return $first[0] * sin($mp)
            + $first[1] * $e * sin($m)
            + $first[2] * sin(2 * $mp)
            + $first[3] * sin(2 * $f)
            + $first[4] * $e * sin($mp - $m)
            + $first[5] * $e * sin($mp + $m)
            + $first[6] * $e * $e * sin(2 * $m)
            - 0.00111 * sin($mp - 2 * $f)
            - 0.00057 * sin($mp + 2 * $f)
            + 0.00056 * $e * sin(2 * $mp + $m)
            - 0.00042 * sin(3 * $mp)
            + 0.00042 * $e * sin($m + 2 * $f)
            + 0.00038 * $e * sin($m - 2 * $f)
            - 0.00024 * $e * sin(2 * $mp - $m)
            - 0.00017 * sin($omega)
            - 0.00007 * sin($mp + 2 * $m)
            + 0.00004 * sin(2 * $mp - 2 * $f)
            + 0.00004 * sin(3 * $m)
            + 0.00003 * sin($mp + $m - 2 * $f)
            + 0.00003 * sin(2 * $mp + 2 * $f)
            - 0.00003 * sin($mp + $m + 2 * $f)
            + 0.00003 * sin($mp - $m + 2 * $f)
            - 0.00002 * sin($mp - $m - 2 * $f)
            - 0.00002 * sin(3 * $mp + $m)
            + 0.00002 * sin(4 * $mp);
    }

    protected function quarterTerms(float $e, float $m, float $mp, float $f, float $omega): float
    {
        return -0.62801 * sin($mp)
            + 0.17172 * $e * sin($m)
            - 0.01183 * $e * sin($mp + $m)
            + 0.00862 * sin(2 * $mp)
            + 0.00804 * sin(2 * $f)
            + 0.00454 * $e * sin($mp - $m)
            + 0.00204 * $e * $e * sin(2 * $m)
            - 0.00180 * sin($mp - 2 * $f)
            - 0.00070 * sin($mp + 2 * $f)
            - 0.00040 * sin(3 * $mp)
            - 0.00034 * $e * sin(2 * $mp - $m)
            + 0.00032 * $e * sin($m + 2 * $f)
            + 0.00032 * $e * sin($m - 2 * $f)
            - 0.00028 * $e * $e * sin($mp + 2 * $m)
            + 0.00027 * $e * sin(2 * $mp + $m)
            - 0.00017 * sin($omega)
            - 0.00005 * sin($mp - $m - 2 * $f)
            + 0.00004 * sin(2 * $mp + 2 * $f)
            - 0.00004 * sin($mp + $m + 2 * $f)
            + 0.00004 * sin($mp - 2 * $m)
            + 0.00003 * sin($mp + $m - 2 * $f)
            + 0.00003 * sin(3 * $m)
            + 0.00002 * sin(2 * $mp - 2 * $f)
            + 0.00002 * sin($mp - $m + 2 * $f)
            - 0.00002 * sin(3 * $mp + $m);
    }
}
