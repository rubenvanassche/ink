<?php

namespace App\Frame\DateCards;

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

/* Every date card drawing by the name the scenarios use. */
enum Decoration: string
{
    case Snow = 'sneeuw-of-vorst';
    case LightRain = 'regendag-licht';
    case Rain = 'regendag';
    case HeavyRain = 'regendag-zwaar';
    case HotDay = 'warme-dag';
    case AutumnWind = 'herfstwind';
    case NewYear = 'nieuwjaar';
    case Epiphany = 'driekoningen';
    case Valentine = 'valentijn';
    case Carnival = 'carnaval';
    case Easter = 'pasen';
    case LabourDay = '1-mei';
    case MothersDay = 'moederdag';
    case NationalDay = '21-juli';
    case FirstSchoolDay = 'eerste-schooldag';
    case ClockChange = 'uur-verzetten';
    case Halloween = 'halloween';
    case Armistice = 'wapenstilstand';
    case Sinterklaas = 'sinterklaas';
    case Birthday = 'verjaardag-in-huis';
    case ChristmasStep1 = 'kerst-stap-1';
    case ChristmasStep2 = 'kerst-stap-2';
    case ChristmasStep3 = 'kerst-stap-3';
    case ChristmasStep4 = 'kerst-stap-4';
    case ChristmasStep5 = 'kerst-stap-5';
    case ChristmasStep6 = 'kerst-stap-6';
    case ChristmasStep7 = 'kerst-stap-7';
    case ChristmasEve = 'kerstavond';
    case PiDay = 'pi-dag';
    case AprilFools = '1-april';
    case TourOfFlanders = 'ronde-van-vlaanderen';
    case ParisRoubaix = 'parijs-roubaix';
    case MayTheFourth = '4-mei';
    case FathersDay = 'vaderdag';
    case LongestDay = 'langste-dag';
    case FridayThe13th = 'vrijdag-de-13e';
    case WeddingDay = 'trouwdag';
    case ShortestDay = 'kortste-dag';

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

    /* Whether the drawing was made for the day number and the month of this date, so it keeps clear of their text. */
    public function fits(CarbonImmutable $date): bool
    {
        $drawing = $this->drawing();

        return in_array($date->day, $drawing->days(), true)
            && in_array(array_keys(CardText::months())[$date->month - 1], $drawing->months(), true);
    }

    public function title(): string
    {
        return match ($this) {
            self::Snow => 'Sneeuw of vorst',
            self::LightRain => 'Lichte regen',
            self::Rain => 'Regendag',
            self::HeavyRain => 'Zware regen',
            self::HotDay => 'Warme dag',
            self::AutumnWind => 'Herfstwind',
            self::NewYear => 'Nieuwjaar',
            self::Epiphany => 'Driekoningen',
            self::Valentine => 'Valentijn',
            self::Carnival => 'Carnaval',
            self::Easter => 'Pasen',
            self::LabourDay => '1 mei',
            self::MothersDay => 'Moederdag',
            self::NationalDay => '21 juli',
            self::FirstSchoolDay => 'Eerste schooldag',
            self::ClockChange => 'Uur verzetten',
            self::Halloween => 'Halloween',
            self::Armistice => 'Wapenstilstand',
            self::Sinterklaas => 'Sinterklaas',
            self::Birthday => 'Verjaardag in huis',
            self::ChristmasStep1 => 'Kerst stap 1',
            self::ChristmasStep2 => 'Kerst stap 2',
            self::ChristmasStep3 => 'Kerst stap 3',
            self::ChristmasStep4 => 'Kerst stap 4',
            self::ChristmasStep5 => 'Kerst stap 5',
            self::ChristmasStep6 => 'Kerst stap 6',
            self::ChristmasStep7 => 'Kerst stap 7',
            self::ChristmasEve => 'Kerstavond',
            self::PiDay => 'Pi-dag',
            self::AprilFools => '1 april',
            self::TourOfFlanders => 'Ronde van Vlaanderen',
            self::ParisRoubaix => 'Parijs-Roubaix',
            self::MayTheFourth => '4 mei',
            self::FathersDay => 'Vaderdag',
            self::LongestDay => 'Langste dag',
            self::ShortestDay => 'Kortste dag',
            self::FridayThe13th => 'Vrijdag de 13e',
            self::WeddingDay => 'Trouwdag',
        };
    }
}
