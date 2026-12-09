<?php

namespace App\Frame\Actions;

use App\Frame\Data\FrameData;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderOutput;
use App\Frame\Scenarios\ScenarioRepository;
use App\Photos\Crop\FramePhotoCrops;
use App\Photos\FramePhoto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

class RenderFrameAction
{
    public function __construct(
        protected ScenarioRepository $scenarios,
        protected Chrome $chrome,
        protected SnapInterfaceToInksAction $snapInterfaceToInks,
        protected DetectPhotoHeightAction $detectPhotoHeight,
        protected DitherPhotoWithCacheAction $ditherPhoto,
        protected ComposeFrameAction $composeFrame,
        protected PackFrameAction $packFrame,
        protected WriteInkPreviewAction $writeInkPreview,
        protected WriteReducedInkPreviewAction $writeReducedInkPreview,
        protected FramePhotoCrops $photoCrops,
    ) {}

    /**
     * @param  array<string, string>  $options
     * @param  ?array<int, RenderOutput>  $outputs  the files the caller needs, every file when null
     * @param  ?CarbonImmutable  $updatedAt  the moment in the footer, the moment of the scenario when null
     * @param  ?RenderedFrame  $into  the folder to render into, a folder per scenario, options and photo when null
     * @param  ?FrameData  $snapshot  the data to render instead of the scenario `$slug`, stored next to the render
     */
    public function execute(
        string $slug,
        array $options = [],
        ?string $photo = null,
        bool $fresh = false,
        ?array $outputs = null,
        ?CarbonImmutable $updatedAt = null,
        ?RenderedFrame $into = null,
        ?FrameData $snapshot = null,
    ): RenderedFrame {
        $outputs ??= RenderOutput::cases();

        $frame = $snapshot ?? $this->scenarios->find($slug);

        $photo = $photo === $frame->photo ? null : $photo;

        $rendered = $into ?? RenderedFrame::for($slug, $options, $photo);

        $updatedAt = $updatedAt?->toIso8601String();

        $photoTuning = $options['photo_tuning'] ?? config('frame.ink_theme.options.photo_tuning.default');

        if (! $fresh && $rendered->hasOutputs($outputs) && $rendered->matchesSnapshot($snapshot) && $rendered->matchesPhotoTuning($photoTuning)) {
            return $rendered;
        }

        $rendered->prepare();

        $rendered->writeSnapshot($snapshot);

        $page = $snapshot === null
            ? fn (array $query) => route('frames.show', ['scenario' => $slug, ...$query], false)
            : fn (array $query) => route('snapshots.show', ['path' => $rendered->directory, ...$query], false);

        $started = hrtime(true);

        if (in_array(RenderOutput::Screen, $outputs, true)) {
            $this->chrome->screenshot(
                $rendered->path('screen.png'),
                $page(['theme' => 'screen', 'layer' => 'full', 'options' => $options, 'photo' => $photo, 'updated_at' => $updatedAt]),
                1200,
                1600,
            );
        }

        $this->chrome->screenshot(
            $rendered->path('interface.png'),
            $page(['theme' => 'ink', 'layer' => 'interface', 'options' => $options, 'updated_at' => $updatedAt]),
            1200,
            1600,
            transparent: true,
        );

        $chromeDone = hrtime(true);

        $interface = $this->snapInterfaceToInks->execute($rendered->path('interface.png'));

        $photoHeight = $this->detectPhotoHeight->execute($interface);

        $photoName = $photo ?? $frame->photo;

        $photoCrop = $photoHeight === 0 ? null : $this->photoCrops->forPhoto($photoName, $interface->width, $photoHeight);

        $crop = $photoCrop?->rectangle();

        $photoLayer = $photoCrop === null
            ? new InkMap($interface->width, 0, '')
            : $this->ditherPhoto->execute(
                FramePhoto::pathOf($photoName),
                $interface->width,
                $photoHeight,
                $crop,
                $this->photoCrops->keptFaces($photoName, $photoCrop),
                $photoTuning,
            );

        $composed = $this->composeFrame->execute($interface, $photoLayer);

        $bytes = $this->packFrame->execute($composed);

        $this->writePreviews($composed, $rendered, $outputs);

        $rendered->writeDetails([
            'scenario' => $slug,
            'options' => $options,
            'photo' => $photo ?? $frame->photo,
            'updated_at' => $updatedAt ?? $frame->updatedAt->toIso8601String(),
            'photo_height' => $photoHeight,
            'photo_crop' => $crop,
            'photo_tuning' => $photoTuning,
            'frame_bytes' => strlen($bytes),
            'outputs' => array_map(fn (RenderOutput $output) => $output->value, $outputs),
            'chrome_ms' => intdiv($chromeDone - $started, 1_000_000),
            'conversion_ms' => intdiv(hrtime(true) - $chromeDone, 1_000_000),
            'rendered_at' => now()->toIso8601String(),
        ]);

        if (in_array(RenderOutput::Frame, $outputs, true)) {
            File::put($rendered->path('frame.bin'), $bytes);
        }

        return $rendered;
    }

    /** @param array<int, RenderOutput> $outputs */
    private function writePreviews(InkMap $composed, RenderedFrame $rendered, array $outputs): void
    {
        $adapted = InkPalette::measured()->adaptedToWhite();

        if (in_array(RenderOutput::Ink, $outputs, true)) {
            $this->writeInkPreview->execute($composed, $rendered->path('ink.png'));
        }

        if (in_array(RenderOutput::InkAdapted, $outputs, true)) {
            $this->writeInkPreview->execute($composed, $rendered->path('ink-adapted.png'), $adapted);
        }

        if (in_array(RenderOutput::InkAdaptedReduced, $outputs, true)) {
            $this->writeReducedInkPreview->execute($composed, $rendered->path('ink-adapted-reduced.png'), 3, $adapted);
        }
    }
}
