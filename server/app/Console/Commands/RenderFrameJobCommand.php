<?php

namespace App\Console\Commands;

use App\Frame\Actions\RenderJobAction;
use App\Frame\Rendering\RenderJob;
use Illuminate\Console\Command;

class RenderFrameJobCommand extends Command
{
    protected $signature = 'render-frame-job
        {job : The job as JSON, written by render-frames}
        {--fresh : Render again even when a stored result exists}';

    protected $description = 'Render one job of render-frames in its own process';

    protected $hidden = true;

    public function handle(RenderJobAction $renderJob): int
    {
        $rendered = $renderJob->execute(RenderJob::fromJson($this->argument('job')), (bool) $this->option('fresh'));

        $this->line($rendered->directory);

        return self::SUCCESS;
    }
}
