<?php

namespace App\Tesserae;

use Illuminate\Http\JsonResponse;

/*
 * A JSON answer to the firmware, with what the device log needs to know about it.
 */
class TesseraeAnswer
{
    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public int $status,
        public array $body,
        public array $headers = [],
        public ?string $deviceId = null,
        public ?string $problem = null,
    ) {}

    public function toResponse(): JsonResponse
    {
        return response()->json($this->body, $this->status, $this->headers);
    }
}
