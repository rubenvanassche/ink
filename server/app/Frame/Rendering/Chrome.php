<?php

namespace App\Frame\Rendering;

use RuntimeException;
use Spatie\Browsershot\Browsershot;

class Chrome
{
    private ?string $address = null;

    /*
     * Renders a page of this app in the Chrome container. The page sets `data-ready` on
     * <html> once its fonts are loaded and its fit script ran. Chrome loads the page by URL,
     * because Browsershot's html() mode writes a file a remote Chrome cannot open.
     *
     * Now and then Chrome captures a transparent screenshot with its white default
     * background. Such a picture has no photo area, so it is taken again, and after the last
     * attempt the render fails instead of sending a frame without its photo.
     */
    public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->save($path, $pathAndQuery, $width, $height, $transparent);

            if (! $transparent) {
                return;
            }

            if ($this->hasTransparentPixel($path)) {
                return;
            }

            logger()->warning("Chrome painted the default background in attempt {$attempt} of `{$pathAndQuery}`.");
        }

        throw new RuntimeException("Chrome painted the default background in every attempt of `{$pathAndQuery}`.");
    }

    protected function save(string $path, string $pathAndQuery, int $width, int $height, bool $transparent): void
    {
        $this->browsershot($pathAndQuery, $width, $height, $transparent)->save($path);
    }

    public function browsershot(string $pathAndQuery, int $width, int $height, bool $transparent = false): Browsershot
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
