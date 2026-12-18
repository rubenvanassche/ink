<?php

namespace App\Photos\Actions;

use App\Device\SlotSchedule;
use App\Photos\Crop\FramePhotoCrops;
use App\Photos\FramePhoto;
use App\Photos\FramePhotos;
use Carbon\CarbonImmutable;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/*
 * The only place that decides the photo of a frame. The slots are numbered since 1970; each
 * round of as many slots as there are usable photos shows every usable photo once, in an order
 * seeded by the round. So the same slot always gives the same photo for the same photos, and
 * the time travel page shows what the device showed. A button press shows another photo than
 * its slot.
 */
class ChooseFramePhotoAction
{
    public function __construct(
        protected FramePhotos $framePhotos,
        protected FramePhotoCrops $crops,
        protected SlotSchedule $schedule,
    ) {}

    public function execute(CarbonImmutable $moment, bool $buttonPress = false): string
    {
        $photos = $this->usable();

        $slotPhoto = $this->slotPhoto($photos, $this->schedule->slotAt($moment));

        if (! $buttonPress || count($photos) === 1) {
            return $slotPhoto;
        }

        $others = array_values(array_diff($photos, [$slotPhoto]));

        return $others[$this->randomizer("button {$moment->getTimestamp()}")->getInt(0, count($others) - 1)];
    }

    /**
     * The album photos that are not hidden and not skipped by the crop rule. Without any, the
     * usable sample photos, or else every sample photo, so a frame always has a photo.
     *
     * @return array<int, string> by name
     */
    public function usable(): array
    {
        $usable = fn (array $photos) => collect($photos)
            ->reject(fn (FramePhoto $photo) => $photo->hidden() || $this->crops->crop($photo)->skipped)
            ->map(fn (FramePhoto $photo) => $photo->name)
            ->all();

        $samples = $this->framePhotos->samples();

        $names = $usable($this->framePhotos->album()) ?: $usable($samples) ?: array_map(fn (FramePhoto $photo) => $photo->name, $samples);

        sort($names);

        return $names;
    }

    /** @param array<int, string> $photos */
    protected function slotPhoto(array $photos, CarbonImmutable $slot): string
    {
        $slotsOfTheDay = $this->schedule->slotsOn($slot);

        $day = intdiv(CarbonImmutable::parse($slot->toDateString(), 'UTC')->getTimestamp(), 86400);

        $number = $day * $slotsOfTheDay->count() + (int) $slotsOfTheDay->search(fn (CarbonImmutable $other) => $other->equalTo($slot));

        $round = intdiv($number, count($photos));

        return $this->order($photos, $round)[$number % count($photos)];
    }

    /**
     * A shuffle per round that never starts with the photo that ended the round before. Two
     * photos simply alternate.
     *
     * @param  array<int, string>  $photos
     * @return array<int, string>
     */
    protected function order(array $photos, int $round): array
    {
        if (count($photos) <= 2) {
            return $photos;
        }

        $order = $this->randomizer("round {$round}")->shuffleArray($photos);

        $before = $this->randomizer('round '.($round - 1))->shuffleArray($photos);

        if ($order[0] === end($before)) {
            [$order[0], $order[1]] = [$order[1], $order[0]];
        }

        return $order;
    }

    protected function randomizer(string $seed): Randomizer
    {
        return new Randomizer(new Xoshiro256StarStar(hash('sha256', $seed, binary: true)));
    }
}
