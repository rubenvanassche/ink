<?php

use App\Frame\Actions\RenderJobAction;
use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\RenderJob;
use App\Frame\Rendering\RenderOutput;

it('renders the job it gets as JSON', function () {
    $job = new RenderJob('frame', '2027-02-07_1000_gewone-dag', ['grid' => 'dotted'], RenderOutput::forOptions(), 'a label');

    $this->mock(RenderJobAction::class)
        ->shouldReceive('execute')
        ->once()
        ->withArgs(fn (RenderJob $received, bool $fresh) => $received == $job && $fresh)
        ->andReturn(new RenderedFrame($job->directory()));

    $this->artisan('render-frame-job', ['job' => $job->toJson(), '--fresh' => true])
        ->expectsOutputToContain($job->directory())
        ->assertSuccessful();
});
