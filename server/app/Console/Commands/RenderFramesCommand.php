<?php

namespace App\Console\Commands;

use App\Frame\Actions\RenderJobAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderJob;
use App\Frame\Rendering\RenderOutput;
use App\Frame\Rendering\SamplePhotos;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;

class RenderFramesCommand extends Command
{
    protected $signature = 'render-frames
        {scenario?* : Scenario slugs, `catalogue` or `colour-chart`, all of them when empty}
        {--options : Also render every choice of every ink theme option}
        {--photos : Also dither every sample photo for the faces page}
        {--fresh : Render again even when a stored result exists}
        {--concurrency=6 : How many items to render at the same time, each in its own process}';

    protected $description = 'Render scenarios through Chrome and convert them to six inks';

    public function handle(ScenarioRepository $scenarios, SamplePhotos $samplePhotos, RenderJobAction $renderJob): int
    {
        $concurrency = (int) $this->option('concurrency');

        if ($concurrency < 1) {
            $this->error('The concurrency must be at least 1.');

            return self::FAILURE;
        }

        $jobs = $this->jobs($scenarios, $samplePhotos);
        $fresh = (bool) $this->option('fresh');
        $started = microtime(true);

        $failed = $concurrency === 1
            ? $this->renderOneByOne($jobs, $renderJob, $fresh)
            : $this->renderInParallel($jobs, $concurrency, $fresh);

        $seconds = round(microtime(true) - $started, 1);
        $rendered = count($jobs) - $failed;

        $this->comment("Rendered {$rendered} items in {$seconds} seconds.");

        if ($failed > 0) {
            $this->error("{$failed} items failed.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Every folder is rendered once. An option choice that equals the default lands in the
     * folder of the scenario itself, so that job also writes what the options page needs.
     *
     * @return array<string, RenderJob> keyed by folder
     */
    protected function jobs(ScenarioRepository $scenarios, SamplePhotos $samplePhotos): array
    {
        $jobs = [];

        foreach ($this->argument('scenario') ?: [...$scenarios->slugs(), 'catalogue', 'colour-chart'] as $name) {
            $kind = in_array($name, ['catalogue', 'colour-chart'], true) ? $name : 'frame';

            $this->addJob($jobs, new RenderJob($kind, $name, outputs: RenderOutput::cases(), label: "`{$name}`"));
        }

        if ($this->option('options')) {
            foreach (config('frame.ink_theme.options') as $key => $definition) {
                $previewScenarios = array_unique([
                    $definition['preview']['scenario'],
                    ...($definition['preview']['frames'] ?? []),
                    ...array_column($definition['preview']['sections'] ?? [], 'scenario'),
                ]);

                foreach (array_keys($definition['choices']) as $choice) {
                    foreach ($previewScenarios as $scenario) {
                        $this->addJob($jobs, new RenderJob(
                            $scenario === 'catalogue' ? 'catalogue' : 'frame',
                            $scenario,
                            [$key => $choice],
                            RenderOutput::forOptions(),
                            "option `{$key}` choice `{$choice}` in `{$scenario}`",
                        ));
                    }
                }
            }
        }

        if ($this->option('photos')) {
            foreach ($samplePhotos->all() as $photo) {
                $this->addJob($jobs, new RenderJob('photo', $photo, label: "photo `{$photo}`"));
            }
        }

        return $jobs;
    }

    /** @param array<string, RenderJob> $jobs */
    protected function addJob(array &$jobs, RenderJob $job): void
    {
        $directory = $job->directory();

        $jobs[$directory] = isset($jobs[$directory])
            ? $jobs[$directory]->withOutputs(...$job->outputs)
            : $job;
    }

    /** @param array<string, RenderJob> $jobs */
    protected function renderOneByOne(array $jobs, RenderJobAction $renderJob, bool $fresh): int
    {
        foreach ($jobs as $job) {
            $this->info("Rendering {$job->label}...");

            $rendered = $renderJob->execute($job, $fresh);

            $this->line("  {$rendered->directory} {$this->timing($rendered->details())}");
        }

        return 0;
    }

    /**
     * Each job runs as `render-frame-job` in a child process, at most `$concurrency` at a time.
     *
     * @param  array<string, RenderJob>  $jobs
     */
    protected function renderInParallel(array $jobs, int $concurrency, bool $fresh): int
    {
        $waiting = array_values($jobs);
        $total = count($waiting);
        $running = [];
        $finished = 0;
        $failed = 0;

        while ($waiting !== [] || $running !== []) {
            while ($waiting !== [] && count($running) < $concurrency) {
                $job = array_shift($waiting);

                $this->info("Rendering {$job->label}...");

                $running[] = [$job, microtime(true), $this->start($job, $fresh)];
            }

            foreach ($running as $index => [$job, $startedAt, $process]) {
                if ($process->running()) {
                    continue;
                }

                unset($running[$index]);

                $result = $process->wait();
                $finished++;
                $seconds = round(microtime(true) - $startedAt, 1);

                if ($result->failed()) {
                    $failed++;

                    $this->error("  [{$finished}/{$total}] Failed {$job->label} after {$seconds} s:");
                    $this->line(trim($result->errorOutput()."\n".$result->output()));

                    continue;
                }

                $details = (new RenderedFrame($job->directory()))->details();

                $this->line("  [{$finished}/{$total}] Finished {$job->label} in {$seconds} s {$this->timing($details)}");
            }

            usleep(20_000);
        }

        return $failed;
    }

    protected function start(RenderJob $job, bool $fresh): InvokedProcess
    {
        return Process::path(base_path())
            ->timeout(600)
            ->start([PHP_BINARY, 'artisan', 'render-frame-job', $job->toJson(), ...($fresh ? ['--fresh'] : [])]);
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
