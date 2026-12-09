<?php

namespace App\Frame\DateCards;

use App\Calendar\Actions\GatherBirthdaysAction;
use App\Calendar\Birthday;
use App\Frame\DateCards\Rules\AnnualDate;
use App\Frame\DateCards\Rules\AnyOf;
use App\Frame\DateCards\Rules\ClockChange;
use App\Frame\DateCards\Rules\DateRange;
use App\Frame\DateCards\Rules\DaysAfter;
use App\Frame\DateCards\Rules\EasterDays;
use App\Frame\DateCards\Rules\FirstWeekdayFrom;
use App\Frame\DateCards\Rules\FixedDate;
use App\Frame\DateCards\Rules\HotDay;
use App\Frame\DateCards\Rules\MovedPerYear;
use App\Frame\DateCards\Rules\NthWeekday;
use App\Frame\DateCards\Rules\Occasion;
use App\Frame\DateCards\Rules\OnDate;
use App\Frame\DateCards\Rules\RainAmount;
use App\Frame\DateCards\Rules\SnowOrFrost;
use App\Frame\DateCards\Rules\Solstice;
use App\Frame\DateCards\Rules\WeekdayOnDay;
use App\Frame\DateCards\Rules\Wind;
use Carbon\CarbonInterface;

/*
 * Every occasion of the date card in one place: when it applies and its priority. On a day the
 * rule with the highest priority that applies wins; no rule means an ordinary card (0).
 * Priorities are unique, so a tie cannot happen (DateCardRulesTest).
 *
 * The numbers follow one rule (docs/ARCHITECTURE.md section 11): a family birthday wins, then
 * the wedding day, then one day cards, then the Christmas steps (the only cards that last
 * several days; New Year has two single days, 31 December and 1 January), then weather, then the plain card. Among the one day cards a race beats
 * Easter Sunday, and Easter Sunday and Halloween beat "Uur verzetten".
 *
 * config.yaml adds the personal dates (the family birthdays of `birthdays` and of the
 * contacts' `contacts.family_list`, and `wedding_day`), moves the races and carnival Sunday in
 * a given year (`date_cards.moved`), switches cards off (`date_cards.off`), forces a card on a
 * date (`date_cards.forced`) and sets the weather thresholds (`date_cards.weather`).
 */
class DateCardRules
{
    public function __construct(protected GatherBirthdaysAction $gatherBirthdays) {}

    /** @return array<int, DateCardRule> highest priority first, without the cards that are off */
    public function all(): array
    {
        $off = config('frame.date_cards.off');

        return collect([...$this->forced(), ...$this->occasions()])
            ->reject(fn (DateCardRule $rule) => $rule->kind !== DateCardRuleKind::Forced && in_array($rule->decoration->value, $off, true))
            ->sortByDesc(fn (DateCardRule $rule) => $rule->priority)
            ->values()
            ->all();
    }

    /** @return array<int, DateCardRule> one rule per card, with config.yaml applied but none switched off */
    public function occasions(): array
    {
        $weather = config('frame.date_cards.weather');
        $tourOfFlanders = $this->movable(Decoration::TourOfFlanders, new NthWeekday(1, CarbonInterface::SUNDAY, 4));

        return [
            $this->personal(Decoration::Birthday, 100, $this->familyBirthdays()),
            $this->personal(Decoration::WeddingDay, 95, $this->weddingDay()),

            $this->day(Decoration::ChristmasEve, 91, new FixedDate(12, 24)),
            $this->day(Decoration::Sinterklaas, 90, new FixedDate(12, 6)),
            $this->day(Decoration::NewYear, 89, new AnyOf(new FixedDate(12, 31), new FixedDate(1, 1))),
            $this->day(Decoration::Epiphany, 88, new FixedDate(1, 6)),
            $this->day(Decoration::Valentine, 87, new FixedDate(2, 14)),
            $this->day(Decoration::LabourDay, 86, new FixedDate(5, 1)),
            $this->day(Decoration::NationalDay, 85, new FixedDate(7, 21)),
            $this->day(Decoration::Armistice, 84, new FixedDate(11, 11)),
            $this->day(Decoration::MothersDay, 83, new AnyOf(new NthWeekday(2, CarbonInterface::SUNDAY, 5), new FixedDate(8, 15))),
            $this->day(Decoration::FathersDay, 82, new NthWeekday(2, CarbonInterface::SUNDAY, 6)),
            $this->day(Decoration::FirstSchoolDay, 81, new FirstWeekdayFrom(9, 1)),
            $this->day(Decoration::TourOfFlanders, 80, $tourOfFlanders),
            $this->day(Decoration::ParisRoubaix, 79, $this->movable(Decoration::ParisRoubaix, new DaysAfter($tourOfFlanders, 7, 'one week after the Ronde van Vlaanderen'))),
            $this->day(Decoration::Easter, 78, new EasterDays(0, 0, 'Easter Sunday')),
            $this->day(Decoration::Carnival, 77, $this->movable(Decoration::Carnival, new EasterDays(-49, -49, 'carnival Sunday, the Sunday before Ash Wednesday (49 days before Easter)'))),
            $this->day(Decoration::Halloween, 76, new FixedDate(10, 31)),
            $this->day(Decoration::ShortestDay, 75, new Solstice(june: false)),
            $this->day(Decoration::LongestDay, 74, new Solstice(june: true)),
            $this->day(Decoration::PiDay, 73, new FixedDate(3, 14)),
            $this->day(Decoration::AprilFools, 72, new FixedDate(4, 1)),
            $this->day(Decoration::MayTheFourth, 71, new FixedDate(5, 4)),
            $this->day(Decoration::FridayThe13th, 70, new WeekdayOnDay(CarbonInterface::FRIDAY, 13)),
            $this->day(Decoration::ClockChange, 69, new ClockChange),

            $this->period(Decoration::ChristmasStep7, 47, new DateRange(12, 25, 12, 30)),
            $this->period(Decoration::ChristmasStep6, 46, new DateRange(12, 22, 12, 23)),
            $this->period(Decoration::ChristmasStep5, 45, new DateRange(12, 19, 12, 21)),
            $this->period(Decoration::ChristmasStep4, 44, new DateRange(12, 16, 12, 18)),
            $this->period(Decoration::ChristmasStep3, 43, new DateRange(12, 13, 12, 15)),
            $this->period(Decoration::ChristmasStep2, 42, new DateRange(12, 10, 12, 12)),
            $this->period(Decoration::ChristmasStep1, 41, new DateRange(12, 7, 12, 9)),
            $this->weather(Decoration::Snow, 26, new SnowOrFrost($weather['frost_below_degrees'], [11, 12, 1, 2, 3])),
            $this->weather(Decoration::HeavyRain, 25, new RainAmount($weather['heavy_rain_mm'], null)),
            $this->weather(Decoration::Rain, 24, new RainAmount($weather['rain_mm'], $weather['heavy_rain_mm'])),
            $this->weather(Decoration::LightRain, 23, new RainAmount($weather['light_rain_mm'], $weather['rain_mm'])),
            $this->weather(Decoration::AutumnWind, 22, new Wind($weather['autumn_wind_beaufort'], [9, 10, 11])),
            $this->weather(Decoration::HotDay, 21, new HotDay($weather['hot_above_degrees'], [5, 6, 7, 8, 9])),
        ];
    }

    /** @return array<int, DateCardRule> */
    protected function forced(): array
    {
        return collect(config('frame.date_cards.forced'))
            ->map(fn (array $forced) => new DateCardRule(Decoration::from($forced['card']), 1000, DateCardRuleKind::Forced, new OnDate($forced['date'])))
            ->all();
    }

    protected function familyBirthdays(): Occasion
    {
        return new AnyOf(...$this->gatherBirthdays
            ->execute()
            ->filter(fn (Birthday $birthday) => $birthday->family)
            ->map(fn (Birthday $birthday) => new AnnualDate($birthday->month, $birthday->day, $birthday->name))
            ->values());
    }

    protected function weddingDay(): Occasion
    {
        $date = config('frame.wedding_day');

        return $date === null ? new AnyOf : AnnualDate::fromConfig($date, 'wedding_day');
    }

    protected function movable(Decoration $decoration, Occasion $calculated): Occasion
    {
        $moved = collect(config('frame.date_cards.moved'))
            ->filter(fn (array $item) => $item['card'] === $decoration->value)
            ->mapWithKeys(fn (array $item) => [(int) substr($item['date'], 0, 4) => $item['date']])
            ->all();

        return new MovedPerYear($calculated, $moved);
    }

    protected function personal(Decoration $decoration, int $priority, Occasion $occasion): DateCardRule
    {
        return new DateCardRule($decoration, $priority, DateCardRuleKind::Personal, $occasion);
    }

    protected function day(Decoration $decoration, int $priority, Occasion $occasion): DateCardRule
    {
        return new DateCardRule($decoration, $priority, DateCardRuleKind::Day, $occasion);
    }

    protected function period(Decoration $decoration, int $priority, Occasion $occasion): DateCardRule
    {
        return new DateCardRule($decoration, $priority, DateCardRuleKind::Period, $occasion);
    }

    protected function weather(Decoration $decoration, int $priority, Occasion $occasion): DateCardRule
    {
        return new DateCardRule($decoration, $priority, DateCardRuleKind::Weather, $occasion);
    }
}
