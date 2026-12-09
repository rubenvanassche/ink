<?php

namespace App\Astronomy;

use Carbon\CarbonImmutable;

/*
 * Sunrise and sunset with the algorithm of the NOAA solar calculator: the upper edge of the
 * sun on the horizon, with the usual refraction (a zenith of 90.833 degrees). It is accurate
 * to about a minute at our latitude, which is all a frame without minutes on the clock needs.
 */
class Sun
{
    public function __construct(
        protected float $latitude,
        protected float $longitude,
    ) {}

    public static function fromConfig(): self
    {
        return new self(config('frame.location.latitude'), config('frame.location.longitude'));
    }

    /*
     * Sunrise and sunset of a local day, in the timezone of `$day`. Null where the sun does not
     * rise or set that day (far north or south only).
     */
    public function times(CarbonImmutable $day): SunTimes
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $day->format('Y-m-d'), 'UTC');

        $rise = $this->event($date, rising: true);
        $set = $this->event($date, rising: false);

        return new SunTimes(
            $rise === null ? null : $rise->setTimezone($day->timezone),
            $set === null ? null : $set->setTimezone($day->timezone),
        );
    }

    /*
     * Two passes: the position of the sun at solar noon gives a first estimate, the position
     * at that estimate gives the answer.
     */
    protected function event(CarbonImmutable $date, bool $rising): ?CarbonImmutable
    {
        $minutes = 720 - 4 * $this->longitude;

        foreach ([1, 2] as $pass) {
            $minutes = $this->eventMinutes($this->julianCentury($date, $minutes), $rising);

            if ($minutes === null) {
                return null;
            }
        }

        return $date->addSeconds((int) round($minutes * 60));
    }

    protected function eventMinutes(float $century, bool $rising): ?float
    {
        ['declination' => $declination, 'equationOfTime' => $equationOfTime] = $this->position($century);

        $latitude = deg2rad($this->latitude);

        $cosHourAngle = cos(deg2rad(90.833)) / (cos($latitude) * cos($declination)) - tan($latitude) * tan($declination);

        if ($cosHourAngle < -1 || $cosHourAngle > 1) {
            return null;
        }

        $hourAngle = rad2deg(acos($cosHourAngle));

        $noon = 720 - 4 * $this->longitude - $equationOfTime;

        return $rising ? $noon - 4 * $hourAngle : $noon + 4 * $hourAngle;
    }

    /** @return array{declination: float, equationOfTime: float} */
    protected function position(float $t): array
    {
        $meanLongitude = deg2rad(fmod(280.46646 + $t * (36000.76983 + $t * 0.0003032), 360));
        $meanAnomaly = deg2rad(357.52911 + $t * (35999.05029 - 0.0001537 * $t));
        $eccentricity = 0.016708634 - $t * (0.000042037 + 0.0000001267 * $t);

        $centre = sin($meanAnomaly) * (1.914602 - $t * (0.004817 + 0.000014 * $t))
            + sin(2 * $meanAnomaly) * (0.019993 - 0.000101 * $t)
            + sin(3 * $meanAnomaly) * 0.000289;

        $omega = deg2rad(125.04 - 1934.136 * $t);
        $apparentLongitude = deg2rad(rad2deg($meanLongitude) + $centre - 0.00569 - 0.00478 * sin($omega));

        $meanObliquity = 23 + (26 + (21.448 - $t * (46.815 + $t * (0.00059 - $t * 0.001813))) / 60) / 60;
        $obliquity = deg2rad($meanObliquity + 0.00256 * cos($omega));

        $y = tan($obliquity / 2) ** 2;

        $equationOfTime = 4 * rad2deg(
            $y * sin(2 * $meanLongitude)
            - 2 * $eccentricity * sin($meanAnomaly)
            + 4 * $eccentricity * $y * sin($meanAnomaly) * cos(2 * $meanLongitude)
            - 0.5 * $y * $y * sin(4 * $meanLongitude)
            - 1.25 * $eccentricity * $eccentricity * sin(2 * $meanAnomaly)
        );

        return [
            'declination' => asin(sin($obliquity) * sin($apparentLongitude)),
            'equationOfTime' => $equationOfTime,
        ];
    }

    protected function julianCentury(CarbonImmutable $date, float $minutes): float
    {
        $julianDay = $date->getTimestamp() / 86400 + 2440587.5 + $minutes / 1440;

        return ($julianDay - 2451545) / 36525;
    }
}
