<?php

namespace App\HomeAssistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/*
 * The connection to Home Assistant's REST API: the address, the token, the timeouts and the
 * errors. It knows nothing about calendars, so groceries, garbage and notifications can use it
 * too. A request is tried once: the callers run on a schedule and try again on the next run.
 */
class HomeAssistantClient
{
    public function __construct(
        protected ?string $url,
        protected ?string $token,
        protected int $timeout,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.home_assistant.url'),
            config('services.home_assistant.token'),
            config('services.home_assistant.timeout'),
        );
    }

    public function isConfigured(): bool
    {
        if (blank($this->url)) {
            return false;
        }

        return filled($this->token);
    }

    /**
     * @param  array<string, string>  $query
     *
     * @throws HomeAssistantException
     */
    public function get(string $path, array $query = []): mixed
    {
        if (blank($this->url)) {
            throw HomeAssistantException::notConfigured('HOME_ASSISTANT_URL');
        }

        if (blank($this->token)) {
            throw HomeAssistantException::notConfigured('HOME_ASSISTANT_TOKEN');
        }

        $url = rtrim($this->url, '/');

        try {
            $response = Http::withToken($this->token)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout($this->timeout)
                ->get("{$url}{$path}", $query);
        } catch (ConnectionException $exception) {
            throw HomeAssistantException::unreachable($url, $exception->getMessage());
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw HomeAssistantException::tokenRefused($response->status());
        }

        if (! $response->successful()) {
            throw HomeAssistantException::failed($path, $response->status());
        }

        $data = json_decode($response->body(), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw HomeAssistantException::unexpectedAnswer($path, 'the answer is not JSON.');
        }

        return $data;
    }
}
