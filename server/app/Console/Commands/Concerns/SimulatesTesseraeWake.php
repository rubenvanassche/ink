<?php

namespace App\Console\Commands\Concerns;

use App\Frame\Actions\WriteInkPreviewAction;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * One wake of the Tesserae firmware v1.71.0, as described in docs/TESSERAE.md: pairing when
 * it has no token, the frame request, the download and the status post. Every answer is
 * checked against that note. The frame is turned back into a picture with the palette codes
 * of their firmware, not with ours, so a wrong translation shows as wrong colours.
 */
trait SimulatesTesseraeWake
{
    protected function simulateTesseraeWake(WriteInkPreviewAction $writeInkPreview): int
    {
        if ($this->option('forget')) {
            Storage::disk('local')->delete('simulator/tesserae.json');

            $this->comment('Forgot the token, the device id and the ETag, like a new board.');
        }

        $state = $this->tesseraeState();
        $server = rtrim($this->argument('url') ?? url('/'), '/');

        $this->info("Tesserae firmware wake against {$server}, MAC {$this->tesseraeMac()}.");

        if (($state['token'] ?? null) === null) {
            $state = $this->pairTesseraeDevice($server, $state);

            if (($state['token'] ?? null) === null) {
                $this->saveTesseraeState($state);

                return $this->tesseraeResult('The device waits for approval and sleeps.');
            }
        }

        if ($this->option('wake') === 'button') {
            $state['button_event_id'] = ($state['button_event_id'] ?? 0) + 1;
        }

        $frame = $this->requestTesseraeFrame($server, $state, $writeInkPreview);

        if ($frame === 'unauthorised') {
            $state['token'] = null;

            $this->saveTesseraeState($state);

            $this->warn('The firmware wipes its token and pairs again on its next wake. It sends no status post.');

            return self::FAILURE;
        }

        $sleep = $this->postTesseraeStatus($server, $state);

        if (is_string($frame) && $frame !== '') {
            $state['etag'] = $frame;
        }

        if ($sleep !== null) {
            $state['sleep'] = $sleep;
        }

        $this->saveTesseraeState($state);

        return $this->tesseraeResult($sleep === null ? 'No usable status answer: the firmware keeps its previous sleep time.' : "Sleep {$sleep} s.");
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function pairTesseraeDevice(string $server, array $state): array
    {
        $probe = $this->tesseraeRequest('GET', "{$server}/api/app/v1", 'probe (Bluetooth setup only)');

        if ($probe !== null) {
            $this->expect($probe->status() === 200, "The probe answered {$probe->status()} instead of 200.");
            $this->expect($probe->json('product') === 'tesserae' && $probe->json('api.name') === 'companion', 'The probe does not name product `tesserae` and api `companion`, so the Bluetooth setup would refuse the URL.');
        }

        $body = [
            'device_id' => $this->tesseraeAnnouncedId(),
            'kind' => 'seeed_ee02',
            'panel_w' => 1200,
            'panel_h' => 1600,
            'fw_version' => $this->tesseraeFirmware(),
            'mac' => $this->tesseraeMac(),
        ];

        $response = $this->tesseraeRequest('POST', "{$server}/api/v1/device/discover", 'discover', json: $body);

        if ($response === null) {
            return $state;
        }

        if ($response->status() !== 200) {
            $this->problem("Discover answered {$response->status()}: the firmware reports `Can't reach the server` and opens its setup page.");

            return $state;
        }

        if ($response->json('registered') !== true) {
            $retry = $response->json('retry_after_s');

            $this->expect(is_int($retry) && $retry >= 30 && $retry <= 604_800, 'retry_after_s is missing or outside 30 seconds to 7 days, so the firmware would sleep 30 or 60 seconds.');
            $this->line('Not registered yet: '.($response->json('next_step') ?? 'no next step given'));

            return [...$state, 'sleep' => $retry];
        }

        $token = $response->json('device_token');
        $deviceId = $response->json('device_id');

        $this->expect(is_string($token) && $token !== '' && strlen($token) < 256, 'Registered without a usable device_token.');
        $this->expect(is_string($deviceId) && preg_match('/^[a-z][a-z0-9_-]{1,31}$/', $deviceId) === 1, "The device_id `{$deviceId}` does not fit the 32 characters the firmware keeps.");

        $this->line("Registered as `{$deviceId}`.");

        return [...$state, 'token' => $token, 'device_id' => $deviceId];
    }

    /*
     * The firmware drops its ETag in memory on a button wake, so the answer is a full frame.
     *
     * @param  array<string, mixed>  $state
     */
    protected function requestTesseraeFrame(string $server, array $state, WriteInkPreviewAction $writeInkPreview): ?string
    {
        $button = $this->option('wake') === 'button';
        $etag = $button ? null : ($state['etag'] ?? null);

        $query = $button ? "?button=refresh&button_event_id={$state['button_event_id']}" : '';

        $response = $this->tesseraeRequest('GET', "{$server}/api/v1/device/{$state['device_id']}/frame{$query}", 'frame', array_filter([
            'Authorization' => "Bearer {$state['token']}",
            'If-None-Match' => $etag === null ? null : "\"{$etag}\"",
        ]));

        if ($response === null) {
            return null;
        }

        return match ($response->status()) {
            200 => $this->downloadTesseraeFrame($server, $response, $writeInkPreview),
            304 => $this->checkTesseraeNotModified($response, $etag),
            204 => $this->noTesseraeFrameYet(),
            401, 403 => 'unauthorised',
            default => $this->problem("The frame request answered {$response->status()}: the firmware keeps its picture."),
        };
    }

    protected function downloadTesseraeFrame(string $server, Response $response, WriteInkPreviewAction $writeInkPreview): ?string
    {
        $url = $response->json('url');
        $renderId = $response->json('render_id');

        $this->expect(is_string($url) && $url !== '' && strlen($url) < 256, 'The 200 answer has no `url` the firmware can hold (under 256 characters).');
        $this->expect($response->json('format') === 'bin', 'format is not `bin`.');
        $this->expect($response->json('panel_w') === 1200 && $response->json('panel_h') === 1600, 'panel_w and panel_h are not 1200 and 1600.');
        $this->expect(is_string($renderId) && preg_match('/^[0-9a-f]{16}$/', $renderId) === 1, 'render_id is not 16 hexadecimal characters.');
        $this->expect($response->header('ETag') === "\"{$renderId}\"", "The ETag `{$response->header('ETag')}` is not the render_id in quotes, so the next wake cannot get a 304.");
        $this->expect(in_array($response->json('button_wake_s'), [null, 0], true), 'button_wake_s is not 0: the device would stay awake after a button press.');

        if (! is_string($url) || $url === '') {
            return null;
        }

        $download = $this->tesseraeRequest('GET', str_starts_with($url, '/') ? "{$server}{$url}" : $url, 'download');

        if ($download === null) {
            return null;
        }

        $bytes = $download->body();

        $this->expect($download->successful(), "The download answered {$download->status()}.");
        $this->expect(strlen($bytes) === 960_000, 'The download has '.strlen($bytes).' bytes; the firmware paints only exactly 960,000.');
        $this->expect($download->header('Content-Length') === '960000', "Content-Length is `{$download->header('Content-Length')}` instead of 960000.");
        $this->expect(substr(hash('sha256', $bytes), 0, 16) === $renderId, 'The download is not the frame the render_id names.');

        if (! $download->successful() || strlen($bytes) !== 960_000) {
            return null;
        }

        $pairs = $this->tesseraePixelPairs();

        if (strspn($bytes, implode('', array_keys($pairs))) !== strlen($bytes)) {
            return $this->problem('The frame holds a nibble that is not a Tesserae ink code; the firmware paints it black.');
        }

        $path = Storage::disk('local')->path("simulator/tesserae-frame-{$renderId}.png");

        Storage::disk('local')->makeDirectory('simulator');

        $writeInkPreview->execute(new InkMap(1200, 1600, strtr($bytes, $pairs)), $path, InkPalette::measured()->adaptedToWhite());

        $this->comment("Painted. Frame written to {$path}");

        return $renderId;
    }

    protected function checkTesseraeNotModified(Response $response, ?string $sentEtag): null
    {
        $this->expect($sentEtag !== null, 'The server answered 304 to a request without If-None-Match.');
        $this->expect($response->body() === '', 'The 304 answer has a body.');
        $this->expect(trim($response->header('ETag'), '"') === $sentEtag, "The 304 answer has ETag `{$response->header('ETag')}` instead of the one that was sent.");

        $this->line('Not modified: the panel keeps its picture.');

        return null;
    }

    protected function noTesseraeFrameYet(): null
    {
        $this->line('No frame yet (204): the panel keeps its picture.');

        return null;
    }

    /** @param array<string, mixed> $state */
    protected function postTesseraeStatus(string $server, array $state): ?int
    {
        $millivolts = (int) ($this->option('low-battery') ? config('frame.battery.cutoff_mv') - 50 : $this->option('battery-mv'));

        $response = $this->tesseraeRequest('POST', "{$server}/api/v1/device/{$state['device_id']}/status", 'status', [
            'Authorization' => "Bearer {$state['token']}",
        ], [
            'battery_mv' => $millivolts,
            'battery_pct' => (int) max(0, min(100, round(($millivolts - 3300) / 9))),
            'rssi' => (int) $this->option('rssi'),
            'ip' => '192.168.1.50',
            'next_sleep_s' => $state['sleep'] ?? 60,
            'fw_version' => $this->tesseraeFirmware(),
            'panel_w' => 1200,
            'panel_h' => 1600,
            'ota' => ['schema' => 1],
            'can_stay_awake' => true,
            'tz' => '',
            'logs' => ['schema' => 1, 'ring_bytes' => 3072],
        ]);

        if ($response === null || $response->status() !== 200) {
            $this->problem('The status post did not get a 200.');

            return null;
        }

        $sleep = $response->json('next_poll_s');

        $this->expect(is_int($sleep) && $sleep >= 30 && $sleep <= 604_800, 'next_poll_s is missing or outside 30 seconds to 7 days, so the firmware would sleep 60 seconds.');
        $this->expect($response->json('ota') === null && ! array_key_exists('ota', $response->json() ?? []), 'The answer holds `ota`: the firmware would try to install an update.');
        $this->expect($response->json('config.always_on') !== true, 'The answer turns on always on mode: the device would stop sleeping.');
        $this->expect(in_array($response->json('config.button_wake_s'), [null, 0], true), 'button_wake_s is not 0: the device would stay awake after a button press.');
        $this->expect(is_int($response->json('server_time')), 'server_time is not a whole number.');

        return is_int($sleep) ? $sleep : null;
    }

    /**
     * Every answer sets the clock of the firmware through its `Date` header.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>|null  $json
     */
    protected function tesseraeRequest(string $method, string $url, string $label, array $headers = [], ?array $json = null): ?Response
    {
        $started = microtime(true);

        try {
            $request = Http::withOptions(['decode_content' => false])->withHeaders($headers)->timeout(30);

            $response = $json === null ? $request->send($method, $url) : $request->send($method, $url, ['json' => $json]);
        } catch (ConnectionException $exception) {
            return $this->problem("{$label}: the request failed: {$exception->getMessage()}");
        }

        $this->line(sprintf('%s %s -> %d after %.2f s', $method, $url, $response->status(), microtime(true) - $started));

        if (str_starts_with($response->header('Content-Type'), 'application/json')) {
            $this->line('  '.$response->body());
        }

        $this->expect(strtotime($response->header('Date')) !== false && preg_match('/^\w{3}, \d{2} \w{3} \d{4} \d{2}:\d{2}:\d{2} GMT$/', $response->header('Date')) === 1, "{$label}: the `Date` header `{$response->header('Date')}` cannot set the clock of the firmware.");

        return $response;
    }

    /*
     * The palette of the Tesserae firmware for this panel (docs/TESSERAE.md section 4),
     * written out here on purpose instead of taken from the server code.
     *
     * @return array<string, string>
     */
    protected function tesseraePixelPairs(): array
    {
        $codes = [0x0 => Ink::Black, 0x1 => Ink::White, 0x2 => Ink::Yellow, 0x3 => Ink::Red, 0x5 => Ink::Blue, 0x6 => Ink::Green];

        $pairs = [];

        foreach ($codes as $leftCode => $left) {
            foreach ($codes as $rightCode => $right) {
                $pairs[chr(($leftCode << 4) | $rightCode)] = chr($left->index()).chr($right->index());
            }
        }

        return $pairs;
    }

    protected function expect(bool $condition, string $problem): void
    {
        if (! $condition) {
            $this->problem($problem);
        }
    }

    protected function tesseraeResult(string $summary): int
    {
        if ($this->problems === []) {
            $this->comment("The Tesserae protocol holds. {$summary}");

            return self::SUCCESS;
        }

        foreach ($this->problems as $problem) {
            $this->error("FAIL {$problem}");
        }

        return self::FAILURE;
    }

    protected function tesseraeMac(): string
    {
        return strtolower((string) $this->option('mac'));
    }

    /*
     * The firmware announces `Seeed_EE02_` and the last three bytes of its MAC address.
     */
    protected function tesseraeAnnouncedId(): string
    {
        return 'Seeed_EE02_'.str_replace(':', '', substr($this->tesseraeMac(), -8));
    }

    protected function tesseraeFirmware(): string
    {
        return $this->option('firmware') === 'simulator' ? '1.71.0' : (string) $this->option('firmware');
    }

    /** @return array<string, mixed> */
    protected function tesseraeState(): array
    {
        if (! Storage::disk('local')->exists('simulator/tesserae.json')) {
            return [];
        }

        return json_decode(Storage::disk('local')->get('simulator/tesserae.json'), true) ?? [];
    }

    /** @param array<string, mixed> $state */
    protected function saveTesseraeState(array $state): void
    {
        Storage::disk('local')->put('simulator/tesserae.json', json_encode($state, JSON_PRETTY_PRINT));
    }
}
