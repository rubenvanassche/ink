<?php

namespace Tests\Support;

use App\Frame\Rendering\Chrome;

class FakeChrome extends Chrome
{
    /** @var array<int, string> */
    public array $urls = [];

    public function __construct(public int $photoHeight = 40, public bool $opaqueLeftColumn = false) {}

    public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false): void
    {
        $this->urls[] = $pathAndQuery;

        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($image, 255, 255, 255, 0));
        imagefilledrectangle($image, 10, $height - 50, 200, $height - 20, imagecolorallocatealpha($image, 0, 0, 0, 0));

        if ($transparent) {
            imagefilledrectangle($image, 0, 0, $width - 1, $this->photoHeight - 1, imagecolorallocatealpha($image, 0, 0, 0, 127));

            if ($this->opaqueLeftColumn) {
                imagefilledrectangle($image, 0, 0, 0, $height - 1, imagecolorallocatealpha($image, 255, 255, 255, 0));
            }
        }

        imagepng($image, $path);
    }
}
