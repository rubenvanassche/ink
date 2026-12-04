<?php

namespace App\Frame\Rendering;

use RuntimeException;
use Spatie\Browsershot\Browsershot;

class Chrome
{
    private ?string $address = null;

    /*
     * Renders a page of this app in the Chrome container. The page sets `data-ready` on
     * <html> once its fonts are loaded and its fit script ran. Browsershot's html() mode writes
     * a temporary file that a remote Chrome cannot open, so Chrome loads the page by URL.
     *
     * Puppeteer makes the background transparent just before it captures. When several
     * renders share the Chrome container, the capture now and then still has the white
     * default background. A transparent screenshot without a single transparent pixel is
     * taken again.
     *
     * A full page screenshot is as tall as the page, at least `$height`. Use it for pages
     * whose length follows their content, such as the catalogue.
     */
    public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false, bool $fullPage = false): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->save($path, $pathAndQuery, $width, $height, $transparent, $fullPage);

            if (! $transparent) {
                return;
            }

            if ($this->hasTransparentPixel($path)) {
                return;
            }

            logger()->warning("Chrome painted the default background in attempt {$attempt} of `{$pathAndQuery}`.");
        }
    }

    protected function save(string $path, string $pathAndQuery, int $width, int $height, bool $transparent, bool $fullPage): void
    {
        $this->browsershot($pathAndQuery, $width, $height, $transparent, $fullPage)->save($path);
    }

    /*
     * A full page screenshot first makes the window as tall as the page. Captured beyond the
     * window instead, Chrome leaves out the backgrounds with `background-attachment: fixed`
     * below the first window height, and the mix tiles (InkMix::cssBackground()) are fixed so
     * they sit on whole pixels from the page origin.
     */
    public function browsershot(string $pathAndQuery, int $width, int $height, bool $transparent = false, bool $fullPage = false): Browsershot
    {
        $browsershot = Browsershot::url(rtrim(config('services.chrome.app_url'), '/').$pathAndQuery)
            ->setRemoteInstance($this->address(), config('services.chrome.port'))
            ->throwOnRemoteConnectionError()
            ->windowSize($width, $height)
            ->deviceScaleFactor(1)
            ->waitForSelector('html[data-ready="true"]')
            ->timeout(config('services.chrome.timeout'));

        if ($transparent) {
            $browsershot->hideBackground();
        }

        if ($fullPage) {
            $browsershot->fullPage()->setOption('captureBeyondViewport', false);
        }

        return $browsershot;
    }

    /*
     * Chrome refuses a DevTools request whose `Host` header is a name other than `localhost`,
     * so a host such as the compose service `chrome` is resolved to its address first.
     */
    protected function address(): string
    {
        return $this->address ??= $this->resolve(config('services.chrome.host'));
    }

    protected function resolve(string $host): string
    {
        if ($host === 'localhost') {
            return $host;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }

        $address = $this->lookUp($host);

        if ($address === $host) {
            throw new RuntimeException("The Chrome host `{$host}` (CHROME_HOST) does not resolve to an address. Check that the Chrome container runs and that the name is right.");
        }

        return $address;
    }

    protected function lookUp(string $host): string
    {
        return gethostbyname($host);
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
