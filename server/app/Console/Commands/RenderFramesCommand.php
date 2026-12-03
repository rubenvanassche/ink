<?php

namespace App\Console\Commands;

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderColourChartAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Actions\RenderPhotoSampleAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\SamplePhotos;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Console\Command;

class RenderFramesCommand extends Command
{
    protected $signature = 'render-frames
        {scenario?* : Scenario slugs, `catalogue` or `colour-chart`, all of them when empty}
        {--options : Also render every choice of every ink theme option}
        {--photos : Also dither every sample photo for the faces page}
        {--fresh : Render again even when a stored result exists}';

    protected $description = 'Render scenarios through Chrome and convert them to six inks';

    public function handle(
        ScenarioRepository $scenarios,
        SamplePhotos $samplePhotos,
        RenderFrameAction $renderFrame,
        RenderCatalogueAction $renderCatalogue,
        RenderColourChartAction $renderColourChart,
        RenderPhotoSampleAction $renderPhotoSample,
    ): int {
        $fresh = (bool) $this->option('fresh');

        $names = $this->argument('scenario') ?: [...$scenarios->slugs(), 'catalogue', 'colour-chart'];

        $count = 0;
        $done = [];
        $started = microtime(true);

        foreach ($names as $name) {
            $this->info("Rendering `{$name}`...");

            $rendered = match ($name) {
                'catalogue' => $renderCatalogue->execute(fresh: $fresh),
                'colour-chart' => $renderColourChart->execute(fresh: $fresh),
                default => $renderFrame->execute($name, fresh: $fresh),
            };

            $done[] = $rendered->directory;

            $this->line("  {$rendered->directory} {$this->timing($rendered->details())}");

            $count++;
        }

        if ($this->option('options')) {
            foreach (config('frame.ink_theme.options') as $key => $definition) {
                foreach (array_keys($definition['choices']) as $choice) {
                    $scenario = $definition['preview']['scenario'];

                    $this->info("Rendering option `{$key}` choice `{$choice}` in `{$scenario}`...");

                    $freshOnce = $fresh && ! in_array(RenderedFrame::for($scenario, [$key => $choice])->directory, $done, true);

                    $rendered = $scenario === 'catalogue'
                        ? $renderCatalogue->execute([$key => $choice], $freshOnce)
                        : $renderFrame->execute($scenario, [$key => $choice], fresh: $freshOnce);

                    $done[] = $rendered->directory;

                    $this->line("  {$rendered->directory} {$this->timing($rendered->details())}");

                    $count++;
                }
            }
        }

        if ($this->option('photos')) {
            foreach ($samplePhotos->all() as $photo) {
                $this->info("Dithering photo `{$photo}`...");

                $renderPhotoSample->execute($photo, fresh: $fresh);

                $count++;
            }
        }

        $seconds = round(microtime(true) - $started, 1);

        $this->comment("Rendered {$count} items in {$seconds} seconds.");

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $details */
    protected function timing(array $details): string
    {
        if (! isset($details['chrome_ms'])) {
            return '';
        }

        return "(Chrome {$details['chrome_ms']} ms, conversion {$details['conversion_ms']} ms)";
    }
}
