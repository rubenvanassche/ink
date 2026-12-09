<?php

namespace App\Frame\Actions;

use App\Calendar\Actions\GatherBirthdaysAction;
use App\Calendar\Birthday;
use App\Frame\Data\DateCardData;
use App\Frame\Data\DayWeatherData;
use App\Frame\DateCards\Decoration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/*
 * The card the rules give the local day of a moment, with the weather of that day or without
 * it: the first card of Decoration that applies and is not switched off in config.yaml. This
 * only decides; KeepDateCardAction stores the card of a device frame.
 */
class ChooseDateCardAction
{
    /** @var Collection<int, Birthday>|null */
    protected ?Collection $familyBirthdays = null;

    public function __construct(protected GatherBirthdaysAction $gatherBirthdays) {}

    public function execute(CarbonImmutable $moment, ?DayWeatherData $weather = null): DateCardData
    {
        $day = $moment->setTimezone(config('frame.schedule.timezone'))->startOfDay();

        $decoration = collect(Decoration::cases())
            ->reject(fn (Decoration $decoration) => in_array($decoration->value, config('frame.date_cards.off'), true))
            ->first(fn (Decoration $decoration) => match ($decoration) {
                Decoration::Birthday => $this->familyBirthdays()->contains(fn (Birthday $birthday) => $birthday->fallsOn($day)),
                Decoration::WeddingDay => $this->weddingDay()?->fallsOn($day) ?? false,
                default => $decoration->appliesOn($day, $weather),
            });

        return DateCardData::forDay($day, $decoration);
    }

    /** @return Collection<int, Birthday> */
    protected function familyBirthdays(): Collection
    {
        return $this->familyBirthdays ??= $this->gatherBirthdays->execute()->filter(fn (Birthday $birthday) => $birthday->family);
    }

    protected function weddingDay(): ?Birthday
    {
        $date = config('frame.wedding_day');

        return $date === null ? null : Birthday::fromConfig(['name' => 'Trouwdag', 'date' => $date]);
    }
}
