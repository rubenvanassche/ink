<?php

use App\Frame\Actions\RenderJobAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderJob;
use App\Frame\Rendering\RenderOutput;
use App\Frame\Scenarios\ScenarioRepository;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

function fakeRenderJobs(): ArrayObject
{
    $jobs = new ArrayObject;

    test()->mock(RenderJobAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(function (RenderJob $job, bool $fresh) use ($jobs) {
            $jobs[] = [$job, $fresh];

            return new RenderedFrame($job->directory());
        });

    return $jobs;
}

it('renders every scenario, the catalogue and the colour chart one by one', function () {
    $slugs = app(ScenarioRepository::class)->slugs();
    $jobs = fakeRenderJobs();

    $this->artisan('render-frames', ['--concurrency' => 1])
        ->expectsOutputToContain("Rendering `{$slugs[0]}`...")
        ->expectsOutputToContain('Rendering `catalogue`...')
        ->expectsOutputToContain('Rendering `colour-chart`...')
        ->expectsOutputToContain('Rendered '.(count($slugs) + 2).' items')
        ->assertSuccessful();

    expect(array_map(fn (array $render) => $render[0]->kind, $jobs->getArrayCopy()))
        ->toBe([...array_fill(0, count($slugs), 'frame'), 'catalogue', 'colour-chart'])
        ->and($jobs[0][0]->outputs)->toBe(RenderOutput::cases())
        ->and($jobs[0][1])->toBeFalse();
});

it('renders every folder once, with what the options page needs for option choices', function () {
    $jobs = fakeRenderJobs();

    $this->artisan('render-frames', ['scenario' => ['2027-02-07_1000_gewone-dag'], '--options' => true, '--photos' => true, '--fresh' => true, '--concurrency' => 1])
        ->assertSuccessful();

    $directories = array_map(fn (array $render) => $render[0]->directory(), $jobs->getArrayCopy());
    $byDirectory = array_combine($directories, array_column($jobs->getArrayCopy(), 0));

    expect($directories)->toBe(array_unique($directories))
        ->and($byDirectory['2027-02-07_1000_gewone-dag/default']->outputs)->toBe(RenderOutput::cases())
        ->and($byDirectory[RenderedFrame::for('2027-02-07_1000_gewone-dag', ['grid' => 'dotted'])->directory]->outputs)->toBe(RenderOutput::forOptions())
        ->and($byDirectory[RenderedFrame::for('2027-02-07_1000_gewone-dag', ['broom' => 'number'])->directory]->kind)->toBe('frame')
        ->and(collect($jobs)->where('0.kind', 'photo'))->toHaveCount(14)
        ->and(collect($jobs)->every(fn (array $render) => $render[1]))->toBeTrue();
});

it('renders several items at the same time in child processes', function () {
    Process::fake();

    $slugs = app(ScenarioRepository::class)->slugs();

    $this->artisan('render-frames', ['--fresh' => true, '--concurrency' => 3])
        ->expectsOutputToContain("Rendering `{$slugs[0]}`...")
        ->expectsOutputToContain('['.(count($slugs) + 2).'/'.(count($slugs) + 2).'] Finished')
        ->expectsOutputToContain('Rendered '.(count($slugs) + 2).' items')
        ->assertSuccessful();

    Process::assertRanTimes(fn (PendingProcess $process) => $process->command[2] === 'render-frame-job'
        && in_array('--fresh', $process->command, true), count($slugs) + 2);

    Process::assertRan(fn (PendingProcess $process) => RenderJob::fromJson($process->command[3])->name === 'colour-chart');
});

it('reports a failed child process and fails', function () {
    Process::fake(['*' => Process::result(errorOutput: 'Chrome is not running', exitCode: 1)]);

    $this->artisan('render-frames', ['scenario' => ['2027-02-07_1000_gewone-dag'], '--concurrency' => 2])
        ->expectsOutputToContain('Failed `2027-02-07_1000_gewone-dag`')
        ->expectsOutputToContain('Chrome is not running')
        ->expectsOutputToContain('1 items failed.')
        ->assertFailed();
});

it('needs a concurrency of at least one', function () {
    $this->artisan('render-frames', ['--concurrency' => 0])
        ->expectsOutputToContain('The concurrency must be at least 1.')
        ->assertFailed();
});
