<?php

namespace App\Preview\TimeTravel;

use App\Frame\Data\FrameData;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use Carbon\CarbonImmutable;

/*
 * The frame of one moment of the time travel page: the snapshot of the device frame it replays,
 * or the frame built from the stored data when no device frame covers the moment.
 */
class TimeTravelFrame
{
    public function __construct(
        public CarbonImmutable $moment,
        public FrameData $frame,
        public ?RenderedFrame $replayed,
    ) {}

    /**
     * The pictures the page shows, by tab.
     *
     * @return array<string, RenderOutput>
     */
    public static function pictures(): array
    {
        return ['Screen' => RenderOutput::Screen, 'Ink (measured)' => RenderOutput::Ink, 'Ink (adapted)' => RenderOutput::InkAdapted];
    }

    /** @return array<int, RenderOutput> */
    public static function outputs(): array
    {
        return array_values(self::pictures());
    }

    /*
     * The half size copy of a picture, for the scaled frame (WriteHalfSizePreviewAction).
     */
    public static function halfFile(RenderOutput $output): string
    {
        return str_replace('.png', '-half.png', $output->value);
    }

    public static function fullFile(string $file): string
    {
        return str_replace('-half.png', '.png', $file);
    }

    /** @return array<int, string> every file a picture of the page may ask for */
    public static function files(): array
    {
        return collect(self::outputs())->flatMap(fn (RenderOutput $output) => [$output->value, self::halfFile($output)])->all();
    }

    public function isReplayed(): bool
    {
        return $this->replayed !== null;
    }

    /*
     * Where the page renders it, one folder per moment, reused while the data stays the same.
     */
    public function renderFolder(): RenderedFrame
    {
        $time = $this->moment->second === 0 ? $this->moment->format('Hi') : $this->moment->format('His');

        return new RenderedFrame("time-travel/{$this->moment->format('Y-m-d')}/{$time}");
    }
}
