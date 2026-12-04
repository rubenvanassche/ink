<?php

use App\Frame\Actions\RenderDateCardSheetAction;
use App\Frame\Actions\WriteDateCardSheetsAction;
use App\Frame\Rendering\RenderedFrame;

it('renders the sheet fresh and writes the review sheets', function () {
    $sheet = new RenderedFrame('date-card-sheet/default');

    $this->mock(RenderDateCardSheetAction::class)->shouldReceive('execute')->once()->with(true)->andReturn($sheet);

    $this->mock(WriteDateCardSheetsAction::class)
        ->shouldReceive('execute')
        ->once()
        ->with($sheet, '/tmp/sheets')
        ->andReturn(['/tmp/sheets/cards4-all.png']);

    $this->artisan('render-date-cards', ['--sheets' => '/tmp/sheets'])
        ->expectsOutputToContain('Wrote `/tmp/sheets/cards4-all.png`.')
        ->expectsOutputToContain('Rendered the sheet, wrote 1 sheets.')
        ->assertSuccessful();
});
