<?php

namespace App\Frame\Actions;

use App\Frame\DateCards\DateCardSheet;
use App\Frame\Rendering\RenderedFrame;
use GdImage;
use Illuminate\Support\Facades\File;
use RuntimeException;

/* Writes the review sheet of the date cards from one sheet render: all cards at 1x. */
class WriteDateCardSheetsAction
{
    public function __construct(protected DateCardSheet $sheet) {}

    /** @return array<int, string> the files written */
    public function execute(RenderedFrame $rendered, string $directory): array
    {
        File::ensureDirectoryExists($directory);

        $sheet = imagecreatefrompng($rendered->path('ink-adapted.png'));

        $files = [
            "{$directory}/cards4-all.png" => $this->crop($sheet, 0, 0, $this->sheet->width, $this->sheet->height()),
        ];

        foreach ($files as $path => $image) {
            if (! imagepng($image, $path)) {
                throw new RuntimeException("Could not write PNG `{$path}`.");
            }
        }

        return array_keys($files);
    }

    protected function crop(GdImage $source, int $x, int $y, int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);

        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopy($image, $source, 0, 0, $x, $y, $width, $height);

        return $image;
    }
}
