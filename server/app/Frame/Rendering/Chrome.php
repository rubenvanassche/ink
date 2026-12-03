<?php

namespace App\Frame\Rendering;

use Spatie\Browsershot\Browsershot;

class Chrome
{
    /*
     * Renders a page of this app in the Chrome container. The page sets `data-ready` on
     * <html> once its fonts are loaded and its fit script ran. Browsershot's html() mode writes
     * a temporary file that a remote Chrome cannot open, so Chrome loads the page by URL.
     */
    public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false): void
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
}
