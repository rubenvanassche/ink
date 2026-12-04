<?php

namespace App\Frame\Rendering;

use Spatie\Browsershot\Browsershot;

class Chrome
{
    /*
     * Renders a page of this app in the Chrome container. The page sets `data-ready` on
     * <html> once its fonts are loaded and its fit script ran. Browsershot's html() mode writes
     * a temporary file that a remote Chrome cannot open, so Chrome loads the page by URL.
     *
     * Puppeteer makes the background transparent just before it captures. When several
     * renders share the Chrome container, the capture now and then still has the white
     * default background. A transparent screenshot without a single transparent pixel is
     * taken again.
     */
    public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->save($path, $pathAndQuery, $width, $height, $transparent);

            if (! $transparent) {
                return;
            }

            if ($this->hasTransparentPixel($path)) {
                return;
            }

            logger()->warning("Chrome painted the default background in attempt {$attempt} of `{$pathAndQuery}`.");
        }
    }

    protected function save(string $path, string $pathAndQuery, int $width, int $height, bool $transparent): void
    {
        $browsershot = Browsershot::url(rtrim(config('services.chrome.app_url'), '/').$pathAndQuery)
            ->setRemoteInstance(config('services.chrome.host'), config('services.chrome.port'))
            ->throwOnRemoteConnectionError()
            ->windowSize($width, $height)
            ->deviceScaleFactor(1)
            ->waitForSelector('html[data-ready="true"]')
            ->timeout(config('services.chrome.timeout'));

        if ($transparent) {
            $browsershot->hideBackground();
        }

        $browsershot->save($path);
    }

    private function hasTransparentPixel(string $path): bool
    {
        $image = @imagecreatefrompng($path);

        if ($image === false) {
            return false;
        }

        for ($y = 0; $y < imagesy($image); $y += 8) {
            for ($x = 0; $x < imagesx($image); $x += 8) {
                if ((imagecolorat($image, $x, $y) >> 24) & 0x7F) {
                    return true;
                }
            }
        }

        return false;
    }
}
