<?php

namespace App\Frame\DateCards;

use App\Frame\Data\DayWeatherData;
use App\Frame\DateCards\Drawings\AprilFoolsDrawing;
use App\Frame\DateCards\Drawings\ArmisticeDrawing;
use App\Frame\DateCards\Drawings\AutumnWindDrawing;
use App\Frame\DateCards\Drawings\BirthdayDrawing;
use App\Frame\DateCards\Drawings\CarnivalDrawing;
use App\Frame\DateCards\Drawings\ChristmasDrawing;
use App\Frame\DateCards\Drawings\ClockChangeDrawing;
use App\Frame\DateCards\Drawings\CyclingDrawing;
use App\Frame\DateCards\Drawings\DayLengthDrawing;
use App\Frame\DateCards\Drawings\EasterDrawing;
use App\Frame\DateCards\Drawings\EpiphanyDrawing;
use App\Frame\DateCards\Drawings\FathersDayDrawing;
use App\Frame\DateCards\Drawings\FirstSchoolDayDrawing;
use App\Frame\DateCards\Drawings\FridayThe13thDrawing;
use App\Frame\DateCards\Drawings\HalloweenDrawing;
use App\Frame\DateCards\Drawings\HotDayDrawing;
use App\Frame\DateCards\Drawings\LabourDayDrawing;
use App\Frame\DateCards\Drawings\MayTheFourthDrawing;
use App\Frame\DateCards\Drawings\MothersDayDrawing;
use App\Frame\DateCards\Drawings\NationalDayDrawing;
use App\Frame\DateCards\Drawings\NewYearDrawing;
use App\Frame\DateCards\Drawings\PiDayDrawing;
use App\Frame\DateCards\Drawings\RainDrawing;
use App\Frame\DateCards\Drawings\SinterklaasDrawing;
use App\Frame\DateCards\Drawings\SnowDrawing;
use App\Frame\DateCards\Drawings\ValentineDrawing;
use App\Frame\DateCards\Drawings\WeddingDayDrawing;
use Carbon\CarbonImmutable;

/*
 * Every date card, highest priority first: on a day the first card that applies wins, no card
 * means an ordinary day. The family birthday and the wedding day come from config.yaml and the
 * contacts, so App\Frame\Actions\ChooseDateCardAction checks those two.
 */
enum Decoration: string
{
    case Birthday = 'verjaardag-in-huis';
    case WeddingDay = 'trouwdag';
    case ChristmasEve = 'kerstavond';
    case Sinterklaas = 'sinterklaas';
    case NewYear = 'nieuwjaar';
    case Epiphany = 'driekoningen';
    case Valentine = 'valentijn';
    case LabourDay = '1-mei';
    case NationalDay = '21-juli';
    case Armistice = 'wapenstilstand';
    case MothersDay = 'moederdag';
    case FathersDay = 'vaderdag';
    case FirstSchoolDay = 'eerste-schooldag';
    case TourOfFlanders = 'ronde-van-vlaanderen';
    case ParisRoubaix = 'parijs-roubaix';
    case Easter = 'pasen';
    case Carnival = 'carnaval';
    case Halloween = 'halloween';
    case ShortestDay = 'kortste-dag';
    case LongestDay = 'langste-dag';
    case PiDay = 'pi-dag';
    case AprilFools = '1-april';
    case MayTheFourth = '4-mei';
    case FridayThe13th = 'vrijdag-de-13e';
    case ClockChange = 'uur-verzetten';
    case ChristmasStep7 = 'kerst-stap-7';
    case ChristmasStep6 = 'kerst-stap-6';
    case ChristmasStep5 = 'kerst-stap-5';
    case ChristmasStep4 = 'kerst-stap-4';
    case ChristmasStep3 = 'kerst-stap-3';
    case ChristmasStep2 = 'kerst-stap-2';
    case ChristmasStep1 = 'kerst-stap-1';
    case Snow = 'sneeuw-of-vorst';
    case HeavyRain = 'regendag-zwaar';
    case Rain = 'regendag';
    case LightRain = 'regendag-licht';
    case AutumnWind = 'herfstwind';
    case HotDay = 'warme-dag';

    /* `$day` is a local day at midnight, `$weather` the forecast of that day or null. */
    public function appliesOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        $date = $day->format('m-d');
        $easter = $day->setDate($day->year, 3, 21)->addDays(easter_days($day->year));
        $september = $day->setDate($day->year, 9, 1);
        $secondSunday = $day->isSunday() && $day->day >= 8 && $day->day <= 14;
        $thresholds = config('frame.date_cards.weather');

        return match ($this) {
            self::Birthday, self::WeddingDay => false,
            self::ChristmasEve => $date === '12-24',
            self::Sinterklaas => $date === '12-06',
            self::NewYear => $date === '12-31' || $date === '01-01',
            self::Epiphany => $date === '01-06',
            self::Valentine => $date === '02-14',
            self::LabourDay => $date === '05-01',
            self::NationalDay => $date === '07-21',
            self::Armistice => $date === '11-11',
            self::MothersDay => ($day->month === 5 && $secondSunday) || $date === '08-15',
            self::FathersDay => $day->month === 6 && $secondSunday,
            self::FirstSchoolDay => $day->isSameDay($september->isWeekend() ? $september->nextWeekday() : $september),
            self::TourOfFlanders => $day->month === 4 && $day->isSunday() && $day->day <= 7,
            self::ParisRoubaix => $day->month === 4 && $secondSunday,
            self::Easter => $day->isSameDay($easter),
            self::Carnival => $day->isSameDay($easter->subDays(49)),
            self::Halloween => $date === '10-31',
            // The local day of the solstice in Belgium, true for 2026 to 2048.
            self::ShortestDay => $date === ($day->addYear()->isLeapYear() ? '12-22' : '12-21'),
            self::LongestDay => $date === ($day->isLeapYear() ? '06-20' : '06-21'),
            self::PiDay => $date === '03-14',
            self::AprilFools => $date === '04-01',
            self::MayTheFourth => $date === '05-04',
            self::FridayThe13th => $day->isFriday() && $day->day === 13,
            self::ClockChange => $day->getOffset() !== $day->addDay()->startOfDay()->getOffset(),
            self::ChristmasStep7 => $date >= '12-25' && $date <= '12-30',
            self::ChristmasStep6 => $date >= '12-22' && $date <= '12-23',
            self::ChristmasStep5 => $date >= '12-19' && $date <= '12-21',
            self::ChristmasStep4 => $date >= '12-16' && $date <= '12-18',
            self::ChristmasStep3 => $date >= '12-13' && $date <= '12-15',
            self::ChristmasStep2 => $date >= '12-10' && $date <= '12-12',
            self::ChristmasStep1 => $date >= '12-07' && $date <= '12-09',
            self::Snow => $weather !== null
                && in_array($day->month, [11, 12, 1, 2, 3], true)
                && ($weather->snowfallCm > 0 || $weather->maxTemperature < $thresholds['frost_below_degrees']),
            self::HeavyRain => $weather !== null && $weather->precipitationMm >= $thresholds['heavy_rain_mm'],
            self::Rain => $weather !== null && $weather->precipitationMm >= $thresholds['rain_mm'] && $weather->precipitationMm < $thresholds['heavy_rain_mm'],
            self::LightRain => $weather !== null && $weather->precipitationMm >= $thresholds['light_rain_mm'] && $weather->precipitationMm < $thresholds['rain_mm'],
            self::AutumnWind => $weather !== null && in_array($day->month, [9, 10, 11], true) && $weather->windBeaufort >= $thresholds['autumn_wind_beaufort'],
            self::HotDay => $weather !== null && in_array($day->month, [5, 6, 7, 8, 9], true) && $weather->maxTemperature > $thresholds['hot_above_degrees'],
        };
    }

    public function drawing(): DateCardDrawing
    {
        return match ($this) {
            self::Snow => new SnowDrawing,
            self::LightRain => new RainDrawing(1),
            self::Rain => new RainDrawing(2),
            self::HeavyRain => new RainDrawing(3),
            self::HotDay => new HotDayDrawing,
            self::AutumnWind => new AutumnWindDrawing,
            self::NewYear => new NewYearDrawing,
            self::Epiphany => new EpiphanyDrawing,
            self::Valentine => new ValentineDrawing,
            self::Carnival => new CarnivalDrawing,
            self::Easter => new EasterDrawing,
            self::LabourDay => new LabourDayDrawing,
            self::MothersDay => new MothersDayDrawing,
            self::NationalDay => new NationalDayDrawing,
            self::FirstSchoolDay => new FirstSchoolDayDrawing,
            self::ClockChange => new ClockChangeDrawing,
            self::Halloween => new HalloweenDrawing,
            self::Armistice => new ArmisticeDrawing,
            self::Sinterklaas => new SinterklaasDrawing,
            self::Birthday => new BirthdayDrawing,
            self::ChristmasStep1 => new ChristmasDrawing(1),
            self::ChristmasStep2 => new ChristmasDrawing(2),
            self::ChristmasStep3 => new ChristmasDrawing(3),
            self::ChristmasStep4 => new ChristmasDrawing(4),
            self::ChristmasStep5 => new ChristmasDrawing(5),
            self::ChristmasStep6 => new ChristmasDrawing(6),
            self::ChristmasStep7 => new ChristmasDrawing(7),
            self::ChristmasEve => new ChristmasDrawing(8),
            self::PiDay => new PiDayDrawing,
            self::AprilFools => new AprilFoolsDrawing,
            self::TourOfFlanders => new CyclingDrawing,
            self::ParisRoubaix => new CyclingDrawing(cobbles: true),
            self::MayTheFourth => new MayTheFourthDrawing,
            self::FathersDay => new FathersDayDrawing,
            self::LongestDay => new DayLengthDrawing(longest: true),
            self::ShortestDay => new DayLengthDrawing(longest: false),
            self::FridayThe13th => new FridayThe13thDrawing,
            self::WeddingDay => new WeddingDayDrawing,
        };
    }

    public function art(): DateCardArt
    {
        return once(fn () => DateCardArt::for($this->drawing()));
    }
}
