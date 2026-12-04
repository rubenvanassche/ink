<?php

namespace App\Frame\Actions;

use App\Frame\DateCards\DateCardSheet;
use App\Frame\Rendering\RenderedFrame;
use GdImage;
use Illuminate\Support\Facades\File;
use RuntimeException;

/* Writes the review sheets of the date cards from one sheet render: all cards, and the open choices at 1x and 2x. */
class WriteDateCardSheetsAction
{
    public function __construct(protected DateCardSheet $sheet) {}

    /** @return array<int, string> the files written */
    public function execute(RenderedFrame $rendered, string $directory): array
    {
        File::ensureDirectoryExists($directory);

        $sheet = imagecreatefrompng($rendered->path('ink-adapted.png'));

        $files = [
            "{$directory}/cards4-all.png" => $this->crop($sheet, 0, 0, $this->sheet->width, $this->sheet->productsHeight()),
            "{$directory}/cards4-choices.png" => $this->choices($sheet),
        ];

        foreach ($files as $path => $image) {
            if (! imagepng($image, $path)) {
                throw new RuntimeException("Could not write PNG `{$path}`.");
            }
        }

        return array_keys($files);
    }

    protected function choices(GdImage $sheet): GdImage
    {
        $top = $this->sheet->choicesTop() - 20;
        $height = $this->sheet->height() - $top;

        $image = $this->canvas($this->sheet->width * 2, $height * 3 + 24);

        imagecopy($image, $sheet, 0, 0, 0, $top, $this->sheet->width, $height);
        imagecopyresized($image, $sheet, 0, $height + 24, 0, $top, $this->sheet->width * 2, $height * 2, $this->sheet->width, $height);

        return $image;
    }

    protected function crop(GdImage $source, int $x, int $y, int $width, int $height): GdImage
    {
        $image = $this->canvas($width, $height);

        imagecopy($image, $source, 0, 0, $x, $y, $width, $height);

        return $image;
    }

    protected function canvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);

        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));

        return $image;
    }
}
