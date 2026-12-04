<?php

namespace Tests\Support;

use App\Frame\Rendering\Chrome;

class FakeChrome extends Chrome
{
    /** @var array<int, string> */
    public array $urls = [];

    /*
     * A full page screenshot comes back `$pageHeight` pixels tall when that is more than the
     * window, the way Chrome captures a page that grew past the window.
     */
    public function __construct(public int $photoHeight = 40, public int $pageHeight = 0) {}

    public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false, bool $fullPage = false): void
    {
        $this->urls[] = $pathAndQuery;

        if ($fullPage) {
            $height = max($height, $this->pageHeight);
        }

        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($image, 255, 255, 255, 0));
        imagefilledrectangle($image, 10, $height - 50, 200, $height - 20, imagecolorallocatealpha($image, 0, 0, 0, 0));

        if ($transparent) {
            imagefilledrectangle($image, 0, 0, $width - 1, $this->photoHeight - 1, imagecolorallocatealpha($image, 0, 0, 0, 127));
        }

        imagepng($image, $path);
    }
}
