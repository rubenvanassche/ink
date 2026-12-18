<?php

namespace App\HomeAssistant;

use Closure;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelData\Data;

/*
 * The last good answer of one Home Assistant source, kept in the cache for `keepMinutes`, and
 * its last error. A source is asked at most once per `pauseMinutes`, so a few button presses in
 * a row ask once. The entity is part of the key, so a changed entity starts without an answer.
 */
class StoredAnswer
{
    /** @param class-string<Data> $type */
    public function __construct(
        protected string $key,
        protected string $type,
        protected int $pauseMinutes,
        protected int $keepMinutes,
    ) {}

    /** @param Closure(): Data $ask */
    public function fresh(Closure $ask): ?Data
    {
        $stored = $this->last();

        if ($stored !== null && $stored->fetchedAt->greaterThan(now()->subMinutes($this->pauseMinutes))) {
            return $stored;
        }

        try {
            $answer = $ask();
        } catch (HttpClientException $exception) {
            Log::warning("Home Assistant failed for {$this->key}: {$exception->getMessage()}");

            Cache::forever("{$this->key}:error", ['message' => $exception->getMessage(), 'at' => now()->toIso8601String()]);

            return $stored;
        }

        Cache::put($this->key, $answer->toJson(), now()->addMinutes($this->keepMinutes));
        Cache::forget("{$this->key}:error");

        return $answer;
    }

    public function last(): ?Data
    {
        $stored = Cache::get($this->key);

        return $stored === null ? null : $this->type::from(json_decode($stored, true));
    }

    /** @return ?array{message: string, at: string} */
    public function lastError(): ?array
    {
        return Cache::get("{$this->key}:error");
    }
}
