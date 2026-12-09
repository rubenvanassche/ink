<?php

namespace App\Contacts;

use DOMDocument;
use DOMElement;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/*
 * The connection to iCloud's CardDAV servers: basic authentication with the Apple ID and the
 * app-specific password of one account, the timeouts, the errors and the multistatus XML. It
 * only talks to hosts under icloud.com over HTTPS, so the password never leaves Apple, also
 * when an answer points elsewhere. A request is tried once: the sync runs on a schedule and
 * tries again on the next run.
 */
class CardDavClient
{
    public function __construct(protected int $timeout) {}

    public static function fromConfig(): self
    {
        return new self(config('services.icloud.timeout'));
    }

    /**
     * @return array<int, DavResponse>
     *
     * @throws ContactsException
     */
    public function propfind(ICloudAccount $account, string $url, string $body, int $depth, string $what): array
    {
        return $this->send($account, 'PROPFIND', $url, $body, $depth, $what);
    }

    /**
     * @return array<int, DavResponse>
     *
     * @throws ContactsException
     */
    public function report(ICloudAccount $account, string $url, string $body, string $what): array
    {
        return $this->send($account, 'REPORT', $url, $body, 1, $what);
    }

    public static function isICloudHost(string $url): bool
    {
        $parts = parse_url($url);

        if (($parts['scheme'] ?? null) !== 'https') {
            return false;
        }

        return preg_match('/(^|\.)icloud\.com$/i', $parts['host'] ?? '') === 1;
    }

    /**
     * @return array<int, DavResponse>
     *
     * @throws ContactsException
     */
    protected function send(ICloudAccount $account, string $method, string $url, string $body, int $depth, string $what): array
    {
        $missing = $account->missingVariables();

        if ($missing !== []) {
            throw ContactsException::notConfigured($missing);
        }

        if (! self::isICloudHost($url)) {
            throw ContactsException::foreignHost((string) parse_url($url, PHP_URL_HOST));
        }

        try {
            $response = Http::withBasicAuth($account->username, $account->appPassword)
                ->withHeaders(['Depth' => (string) $depth])
                ->withBody($body, 'application/xml; charset=utf-8')
                ->connectTimeout(10)
                ->timeout($this->timeout)
                ->send($method, $url);
        } catch (ConnectionException $exception) {
            throw ContactsException::unreachable((string) parse_url($url, PHP_URL_HOST), $exception->getMessage());
        }

        if ($response->status() === 401) {
            throw ContactsException::passwordRefused($account->number);
        }

        if ($response->status() !== 207) {
            throw ContactsException::failed($what, $response->status());
        }

        return $this->responses($response->body(), $what);
    }

    /** @return array<int, DavResponse> */
    protected function responses(string $xml, string $what): array
    {
        $document = new DOMDocument;

        if (trim($xml) === '' || ! @$document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
            throw ContactsException::unexpectedAnswer($what, 'the answer is not XML.');
        }

        $responses = [];

        foreach ($document->getElementsByTagNameNS('DAV:', 'response') as $response) {
            $href = $response->getElementsByTagNameNS('DAV:', 'href')->item(0);

            if ($href === null) {
                continue;
            }

            $responses[] = new DavResponse(trim($href->textContent), $this->foundProperties($response));
        }

        return $responses;
    }

    /** @return array<string, DOMElement> */
    protected function foundProperties(DOMElement $response): array
    {
        $properties = [];

        foreach ($response->getElementsByTagNameNS('DAV:', 'propstat') as $propstat) {
            $status = $propstat->getElementsByTagNameNS('DAV:', 'status')->item(0)?->textContent ?? '';

            if (! str_contains($status, ' 200 ')) {
                continue;
            }

            $prop = $propstat->getElementsByTagNameNS('DAV:', 'prop')->item(0);

            foreach ($prop?->childNodes ?? [] as $node) {
                if ($node instanceof DOMElement) {
                    $properties[$node->localName] = $node;
                }
            }
        }

        return $properties;
    }
}
