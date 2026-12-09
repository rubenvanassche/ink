<?php

namespace App\Device\Actions;

use App\Device\FrameContent;
use App\Frame\Rendering\SamplePhotos;
use App\Frame\Scenarios\ScenarioRepository;
use Carbon\CarbonImmutable;

/*
 * The only place that decides the fake part of a device frame: the photo (GatherFrameDataAction
 * takes the rest from real data). Every hour moves one step through the sample photos, so
 * consecutive frames differ. A button press shows another photo than the slot frame of that
 * hour. The scenario it still names is no longer used since the widgets became real in
 * milestone 6. Milestone 8 replaces this with the real photos.
 */
class ChooseFakeFrameContentAction
{
    public function __construct(
        protected ScenarioRepository $scenarios,
        protected SamplePhotos $samplePhotos,
    ) {}

    public function execute(CarbonImmutable $moment, bool $buttonPress = false): FrameContent
    {
        $scenarios = $this->scenarios->slugs();
        $photos = $this->samplePhotos->all();

        $hour = intdiv($moment->getTimestamp(), 3600);
        $photo = $hour % count($photos);

        if ($buttonPress) {
            $photo = ($photo + 1 + intdiv($moment->getTimestamp(), 60) % (count($photos) - 1)) % count($photos);
        }

        return new FrameContent($scenarios[$hour % count($scenarios)], $photos[$photo]);
    }
}
