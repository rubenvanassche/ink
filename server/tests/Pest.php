<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Actions\RenderPhotoSampleAction;
use App\Frame\Rendering\RenderedFrame;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

function fakeRenders(): void
{
    test()->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(fn (string $slug) => new RenderedFrame("{$slug}/default"));

    test()->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->andReturn(new RenderedFrame('catalogue/default'));

    test()->mock(RenderPhotoSampleAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(fn (string $photo) => new RenderedFrame("photos/{$photo}"));
}

/*
 * Storage::fake() uses one folder per disk name, which two test runs at the same time
 * (two agents, two terminals) share and empty under each other. Every test gets its own.
 */
function fakeFramesDisk(): void
{
    $root = sys_get_temp_dir().'/familieframe-test-frames-'.Str::random(12);

    Storage::set('frames', Storage::createLocalDriver(['root' => $root, 'throw' => true]));

    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
}
