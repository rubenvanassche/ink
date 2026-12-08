<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SimulatesTesseraeWake;
use App\Frame\Actions\UnpackFrameAction;
use App\Frame\Actions\WriteInkPreviewAction;
use App\Frame\Inks\InkPalette;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SimulateDeviceCommand extends Command
{
    use SimulatesTesseraeWake;

    protected $signature = 'simulate-device
        {url? : The frame endpoint, the local one when empty. With --tesserae the server address, the local one when empty}
        {--tesserae : Behave like the Tesserae firmware v1.71.0 for one wake instead of our own firmware (docs/TESSERAE.md)}
        {--mac=aa:bb:cc:5e:ed:02 : With --tesserae, the MAC address the device announces}
        {--wake=timer : X-Wake-Reason: timer, button or power}
        {--battery-mv=3950 : X-Battery-Mv}
        {--device-id=simulator : X-Device-Id}
        {--firmware=simulator : X-Firmware}
        {--rssi=-60 : X-Rssi}
        {--wifi-ms=900 : X-Wifi-Ms}
        {--reset-reason= : X-Reset-Reason, `deepsleep` after a timer or button wake and `poweron` after a power wake when empty}
        {--prev-awake-ms= : X-Prev-Awake-Ms, the remembered value when empty}
        {--prev-result= : X-Prev-Result, the remembered value when empty}
        {--failed-wakes= : X-Failed-Wakes, the remembered value when empty}
        {--etag= : Send this ETag instead of the remembered one}
        {--low-battery : Send a battery voltage 50 mV below the cutoff instead of --battery-mv}
        {--forget : Forget the remembered ETag and wake results first, like a battery change. With --tesserae also the token, like a new board}';

    protected $description = 'Send the request of the firmware, check the answer against the contract and write the frame as a picture';

    /** @var array<int, string> */
    protected array $problems = [];

    public function handle(UnpackFrameAction $unpackFrame, WriteInkPreviewAction $writeInkPreview): int
    {
        if ($this->option('tesserae')) {
            return $this->simulateTesseraeWake($writeInkPreview);
        }

        if ($this->option('forget')) {
            Storage::disk('local')->delete('simulator/state.json');

            $this->comment('Forgot the remembered ETag and wake results.');
        }

        $state = $this->state();
        $url = $this->argument('url') ?? route('deviceFrames.show');
        $headers = $this->requestHeaders($state);

        $this->info("GET {$url}");
        $this->table(['Request header', 'Value'], collect($headers)->map(fn (string $value, string $name) => [$name, $value])->values());

        $started = microtime(true);

        try {
            $response = Http::withOptions(['decode_content' => false])
                ->withHeaders($headers)
                ->timeout(180)
                ->get($url);
        } catch (ConnectionException $exception) {
            $this->error("The request failed: {$exception->getMessage()}");

            $this->remember($state, 'http_failed', $started);

            return self::FAILURE;
        }

        $this->line("Answered {$response->status()} after ".round(microtime(true) - $started, 2).' s.');
        $this->table(['Response header', 'Value'], collect($response->headers())->map(fn (array $values, string $name) => [$name, implode(', ', $values)])->values());

        $this->checkCommonHeaders($response);

        $picture = match ($response->status()) {
            200 => $this->checkFrame($response, $unpackFrame, $writeInkPreview),
            304 => $this->checkNotModified($response, $headers['If-None-Match'] ?? null),
            503 => $this->checkUnavailable($response),
            default => $this->problem("Status {$response->status()} is not part of the contract."),
        };

        if ($this->problems !== []) {
            foreach ($this->problems as $problem) {
                $this->error("FAIL {$problem}");
            }

            $this->remember($state, 'http_failed', $started);

            return self::FAILURE;
        }

        if ($response->status() === 503) {
            $this->remember($state, 'http_failed', $started);

            return self::FAILURE;
        }

        if ($this->belowBatteryCutoff($headers['X-Battery-Mv'] ?? null)) {
            $this->warn('The battery is below the cutoff: the device would not download or paint, and reports `low_battery` next time.');

            $this->remember($state, 'low_battery', $started);
        }

        if (! $this->belowBatteryCutoff($headers['X-Battery-Mv'] ?? null)) {
            $this->remember($state, $response->status() === 304 ? 'unchanged' : 'ok', $started, $response->header('ETag'));
        }

        $this->comment($response->status() === 304
            ? "The contract holds. Not modified, the panel keeps its picture. Sleep {$response->header('X-Sleep-Seconds')} s."
            : "The contract holds. Sleep {$response->header('X-Sleep-Seconds')} s.");

        if (is_string($picture)) {
            $this->comment("Frame written to {$picture}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, string>
     */
    protected function requestHeaders(array $state): array
    {
        $wake = (string) $this->option('wake');

        return array_filter([
            'User-Agent' => "familieframe/{$this->option('firmware')}",
            'If-None-Match' => $this->option('etag') ?? $state['etag'] ?? null,
            'X-Device-Id' => $this->option('device-id'),
            'X-Firmware' => $this->option('firmware'),
            'X-Wake-Reason' => $wake,
            'X-Battery-Mv' => $this->option('low-battery') ? (string) (config('frame.battery.cutoff_mv') - 50) : $this->option('battery-mv'),
            'X-Rssi' => $this->option('rssi'),
            'X-Wifi-Ms' => $this->option('wifi-ms'),
            'X-Reset-Reason' => $this->option('reset-reason') ?? ($wake === 'power' ? 'poweron' : 'deepsleep'),
            'X-Prev-Awake-Ms' => $this->option('prev-awake-ms') ?? $state['prev_awake_ms'] ?? null,
            'X-Prev-Result' => $this->option('prev-result') ?? $state['prev_result'] ?? null,
            'X-Failed-Wakes' => $this->option('failed-wakes') ?? $state['failed_wakes'] ?? null,
        ], fn (mixed $value) => $value !== null && $value !== '');
    }

    protected function checkCommonHeaders(Response $response): void
    {
        $sleep = $response->header('X-Sleep-Seconds');

        if (! preg_match('/^\d+$/', $sleep)) {
            $this->problem("X-Sleep-Seconds `{$sleep}` is not a whole number of seconds.");
        }

        if (preg_match('/^\d+$/', $sleep) && ((int) $sleep < 60 || (int) $sleep > 86_400)) {
            $this->problem("X-Sleep-Seconds {$sleep} is outside 60 seconds to 24 hours.");
        }

        if (str_contains(strtolower($response->header('Transfer-Encoding')), 'chunked')) {
            $this->problem('The response uses chunked encoding.');
        }

        if ($response->header('Content-Encoding') !== '') {
            $this->problem("The response is compressed with `{$response->header('Content-Encoding')}`.");
        }
    }

    protected function checkFrame(Response $response, UnpackFrameAction $unpackFrame, WriteInkPreviewAction $writeInkPreview): ?string
    {
        $bytes = $response->body();
        $etag = $response->header('ETag');

        if ($response->header('Content-Length') !== '960000') {
            $this->problem("Content-Length is `{$response->header('Content-Length')}` instead of 960000.");
        }

        if (strlen($bytes) !== 960_000) {
            $this->problem('The body has '.strlen($bytes).' bytes instead of 960,000.');

            return null;
        }

        if (! preg_match('/^"[0-9a-f]{32}"$/', $etag)) {
            $this->problem("ETag `{$etag}` is not 32 hexadecimal characters in quotes.");
        }

        if (trim($etag, '"') !== hash('xxh128', $bytes)) {
            $this->problem('ETag is not the xxh128 hash of the body.');
        }

        try {
            $frame = $unpackFrame->execute($bytes);
        } catch (Throwable $exception) {
            $this->problem("The body is not a frame: {$exception->getMessage()}");

            return null;
        }

        $path = Storage::disk('local')->path('simulator/frame-'.substr(hash('xxh128', $bytes), 0, 12).'.png');

        Storage::disk('local')->makeDirectory('simulator');

        $writeInkPreview->execute($frame, $path, InkPalette::measured()->adaptedToWhite());

        return $path;
    }

    protected function checkNotModified(Response $response, ?string $sentEtag): null
    {
        if ($sentEtag === null) {
            $this->problem('The server answered 304 to a request without If-None-Match.');
        }

        if ($response->body() !== '') {
            $this->problem('The 304 response has a body.');
        }

        if ($sentEtag !== null && trim($response->header('ETag'), '"') !== trim($sentEtag, '"')) {
            $this->problem("The 304 response has ETag `{$response->header('ETag')}` instead of the `{$sentEtag}` that was sent.");
        }

        return null;
    }

    protected function checkUnavailable(Response $response): null
    {
        if ($response->header('X-Sleep-Seconds') !== '3600') {
            $this->problem('A 503 response must ask for one hour of sleep.');
        }

        $this->warn('The server has no frame (503). The answer follows the contract, but there is no frame to check.');

        return null;
    }

    /*
     * The same test as the firmware: below the cutoff it does not paint, and a reading under
     * the plausible minimum is broken and ignored.
     */
    protected function belowBatteryCutoff(?string $millivolts): bool
    {
        if ($millivolts === null) {
            return false;
        }

        if (! preg_match('/^\d+$/', $millivolts)) {
            return false;
        }

        if ((int) $millivolts < config('frame.battery.plausible_min_mv')) {
            return false;
        }

        return (int) $millivolts < config('frame.battery.cutoff_mv');
    }

    protected function problem(string $problem): null
    {
        $this->problems[] = $problem;

        return null;
    }

    /** @return array<string, mixed> */
    protected function state(): array
    {
        if (! Storage::disk('local')->exists('simulator/state.json')) {
            return [];
        }

        return json_decode(Storage::disk('local')->get('simulator/state.json'), true) ?? [];
    }

    /**
     * The device keeps the ETag and the result of this wake in RTC memory and reports the
     * result with its next request. A failed wake keeps the old ETag, because the panel still
     * shows the old frame.
     *
     * @param  array<string, mixed>  $state
     */
    protected function remember(array $state, string $result, float $started, ?string $etag = null): void
    {
        $failed = ! in_array($result, ['ok', 'unchanged', 'low_battery'], true);

        Storage::disk('local')->put('simulator/state.json', json_encode([
            'etag' => $etag === null || $etag === '' ? $state['etag'] ?? null : $etag,
            'prev_result' => $result,
            'prev_awake_ms' => (int) round((microtime(true) - $started) * 1000),
            'failed_wakes' => $failed ? ($state['failed_wakes'] ?? 0) + 1 : 0,
        ], JSON_PRETTY_PRINT));
    }
}
