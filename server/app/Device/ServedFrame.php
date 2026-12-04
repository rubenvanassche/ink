<?php

namespace App\Device;

use App\Frame\Rendering\RenderedFrame;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

class ServedFrame
{
    public function __construct(
        public int $status,
        public int $sleepSeconds,
        public ?string $bytes = null,
        public ?string $etag = null,
        public ?CarbonImmutable $slot = null,
        public ?RenderedFrame $frame = null,
        public bool $renderedOnRequest = false,
    ) {}

    /*
     * Every response carries its length, so neither PHP nor a proxy falls back to chunked
     * encoding. The firmware reads exactly 960,000 bytes and has no chunk decoder.
     */
    public function toResponse(): Response
    {
        $headers = array_filter([
            'ETag' => $this->etag,
            'X-Sleep-Seconds' => (string) $this->sleepSeconds,
        ]);

        if ($this->status !== 200) {
            return response('', $this->status, [...$headers, 'Content-Length' => '0']);
        }

        return response($this->bytes, 200, [
            ...$headers,
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) strlen($this->bytes),
        ]);
    }
}
