<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Actions\RenderPhotoSampleAction;
use App\Frame\Rendering\RenderedFrame;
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
