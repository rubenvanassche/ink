<?php

namespace App\Photos\Actions;

use App\Models\PhotoShowing;
use App\Photos\FramePhoto;
use App\Photos\FramePhotos;
use App\Photos\PhotoReview;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/*
 * The only place that decides the photo of a frame (docs/ARCHITECTURE.md, section 9).
 *
 * The photos are the usable ones of FramePhotos: not hidden, not skipped by the crop rule.
 * When no album photo is usable, the usable sample photos; when none of those either, every
 * sample photo, so a frame always has a photo.
 *
 * A device frame (`record`) draws without repeats: a round shows every usable photo once in a
 * random order, then the next round starts, never with the photo shown last. The draw is
 * stored per slot (PhotoShowing), so the same slot rendered again shows the same photo, and
 * it is seeded by the slot, so the same history gives the same draw. A photo added during a
 * round joins that round; a removed or hidden photo drops out. When the stored photo of a slot
 * became unusable, the slot draws again. A button press is a draw of its own, never the photo
 * of the slot frame of that hour when there is another one.
 *
 * Other callers (the time travel page) never store anything: they get the photo a device
 * frame showed in that slot, or else step through the usable photos by the hour.
 */
class ChooseFramePhotoAction
{
    public function __construct(
        protected FramePhotos $framePhotos,
        protected ReviewFramePhotosAction $reviewFramePhotos,
    ) {}

    public function execute(CarbonImmutable $moment, bool $buttonPress = false, bool $record = false): string
    {
        $moment = $moment->utc();

        $photos = $this->usable();

        $slot = ($buttonPress ? 'button:' : 'slot:').$moment->format('Y-m-d\TH:i:s\Z');

        $byName = collect($photos)->keyBy('name');

        $stored = $this->showing($slot);

        if ($stored !== null && $byName->has($stored->photo)) {
            return $stored->photo;
        }

        if (! $record) {
            return $photos[intdiv($moment->getTimestamp(), 3600) % count($photos)]->name;
        }

        $round = (int) PhotoShowing::query()->where('slot', '!=', $slot)->max('round');

        $shownInRound = PhotoShowing::query()
            ->where('round', $round)
            ->where('slot', '!=', $slot)
            ->pluck('photo_key')
            ->all();

        $avoid = $buttonPress ? $this->slotPhotoBefore($moment) : null;

        $candidates = $this->without($photos, [...$shownInRound, $avoid]);

        if ($candidates === []) {
            $round++;

            $candidates = $this->without($photos, [$this->lastShownKey($slot), $avoid]);
        }

        if ($candidates === []) {
            $candidates = $photos;
        }

        $randomizer = new Randomizer(new Xoshiro256StarStar(hash('sha256', $slot, binary: true)));

        $photo = $candidates[$randomizer->pickArrayKeys($candidates, 1)[0]];

        PhotoShowing::query()->updateOrCreate(['slot' => $slot], [
            'photo' => $photo->name,
            'photo_key' => $photo->key,
            'round' => $round,
            'shown_at' => $moment,
        ]);

        return $photo->name;
    }

    /** @return array<int, FramePhoto> sorted by key, so the draw does not depend on the order of the albums */
    protected function usable(): array
    {
        $usable = $this->reviewed($this->framePhotos->albumFramePhotos());

        if ($usable === []) {
            $usable = $this->reviewed($this->framePhotos->samples());
        }

        if ($usable === []) {
            $usable = $this->framePhotos->samples();
        }

        usort($usable, fn (FramePhoto $a, FramePhoto $b) => strcmp($a->key, $b->key));

        return $usable;
    }

    /**
     * @param  array<int, FramePhoto>  $photos
     * @return array<int, FramePhoto>
     */
    protected function reviewed(array $photos): array
    {
        return collect($this->reviewFramePhotos->execute($photos))
            ->filter(fn (PhotoReview $review) => $review->usable())
            ->map(fn (PhotoReview $review) => $review->photo)
            ->values()
            ->all();
    }

    /**
     * Never the only photo away: with one candidate left the avoided photo shows anyway.
     *
     * @param  array<int, FramePhoto>  $photos
     * @param  array<int, ?string>  $keys
     * @return array<int, FramePhoto>
     */
    protected function without(array $photos, array $keys): array
    {
        return array_values(array_filter($photos, fn (FramePhoto $photo) => ! in_array($photo->key, $keys, true)));
    }

    protected function showing(string $slot): ?PhotoShowing
    {
        try {
            return PhotoShowing::query()->where('slot', $slot)->first();
        } catch (QueryException) {
            return null;
        }
    }

    protected function slotPhotoBefore(CarbonImmutable $moment): ?string
    {
        return PhotoShowing::query()
            ->where('slot', 'like', 'slot:%')
            ->where('shown_at', '<=', $moment)
            ->orderByDesc('shown_at')
            ->value('photo_key');
    }

    protected function lastShownKey(string $slot): ?string
    {
        return PhotoShowing::query()
            ->where('slot', '!=', $slot)
            ->orderByDesc('shown_at')
            ->orderByDesc('id')
            ->value('photo_key');
    }
}
