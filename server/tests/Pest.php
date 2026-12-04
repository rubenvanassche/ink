<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Actions\RenderPhotoSampleAction;
use App\Frame\Rendering\RenderedFrame;
use Carbon\CarbonImmutable;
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

function fakeFramesDisk(): void
{
    fakeDisk('frames');
}

/*
 * Storage::fake() uses one folder per disk name, which two test runs at the same time
 * (two agents, two terminals) share and empty under each other. Every test gets its own.
 */
function fakeDisk(string $disk): void
{
    $root = sys_get_temp_dir()."/familieframe-test-{$disk}-".Str::random(12);

    Storage::set($disk, Storage::createLocalDriver(['root' => $root, 'throw' => true]));

    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
}

function brussels(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'Europe/Brussels');
}

function storeDeviceFrame(RenderedFrame $frame, string $byte = "\x00"): string
{
    $bytes = str_repeat($byte, 960_000);

    Storage::disk('frames')->put("{$frame->directory}/frame.bin", $bytes);

    return '"'.hash('xxh128', $bytes).'"';
}

function writeConfigFile(string $yaml): string
{
    $path = config('frame.data_path').'/config.yaml';

    File::ensureDirectoryExists(dirname($path));
    File::put($path, $yaml);

    return $path;
}
