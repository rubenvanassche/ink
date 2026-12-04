<?php

use App\Frame\Actions\WriteDateCardSheetsAction;
use App\Frame\DateCards\DateCardSheet;
use App\Frame\Rendering\RenderedFrame;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

it('writes all cards and the open choices at 1x and 2x', function () {
    fakeFramesDisk();

    $sheet = new DateCardSheet;

    $rendered = new RenderedFrame('date-card-sheet/default');
    $rendered->prepare();
    imagepng(imagecreatetruecolor($sheet->width, $sheet->height()), $rendered->path('ink-adapted.png'));

    $directory = sys_get_temp_dir().'/familieframe-test-sheets-'.Str::random(12);

    $files = app(WriteDateCardSheetsAction::class)->execute($rendered, $directory);

    $choices = $sheet->height() - $sheet->choicesTop() + 20;

    expect($files)->toBe(["{$directory}/cards4-all.png", "{$directory}/cards4-choices.png"])
        ->and(array_slice(getimagesize("{$directory}/cards4-all.png"), 0, 2))->toBe([$sheet->width, $sheet->productsHeight()])
        ->and(array_slice(getimagesize("{$directory}/cards4-choices.png"), 0, 2))->toBe([$sheet->width * 2, $choices * 3 + 24]);

    File::deleteDirectory($directory);
});
