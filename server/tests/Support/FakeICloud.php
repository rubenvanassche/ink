<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * iCloud's CardDAV server for tests, with the answers measured on a real account: the
 * principal on contacts.icloud.com, the address book home on a partition host, one address
 * book with a ctag, and the two addressbook-query reports (the lists, the cards with a
 * birthday). Every person is invented. A step answers with the status in `$fail` instead.
 */
class FakeICloud
{
    public string $principal = '/123456/principal/';

    public string $home = 'https://p42-contacts.icloud.com:443/123456/carddavhome/';

    public string $ctag = 'ctag-1';

    /** @var array<int, string> group cards */
    public array $groups = [];

    /** @var array<int, string> cards with a birthday */
    public array $cards = [];

    /** A home the account had before it moved to another partition: it answers with `$fail['old home']`. */
    public string $oldHome = 'https://p7-contacts.icloud.com:443/123456/carddavhome/';

    /** @var array<string, int> by step: root, principal, home, old home, groups, cards */
    public array $fail = [];

    /** @var array<int, string> the steps asked, in order */
    public array $asked = [];

    public static function card(string $uid, string $fullName, string $name, ?string $birthday = null, string $extra = ''): string
    {
        $lines = [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'PRODID:-//Apple Inc.//iOS 26.1//EN',
            "N:{$name}",
            "FN:{$fullName}",
            $birthday === null ? null : (str_contains($birthday, ':') ? "BDAY{$birthday}" : "BDAY;VALUE=date:{$birthday}"),
            'TEL;type=CELL;type=VOICE;type=pref:+32 470 00 00 00',
            $extra === '' ? null : $extra,
            "UID:{$uid}",
            'END:VCARD',
        ];

        return implode("\r\n", array_filter($lines))."\r\n";
    }

    /** @param array<int, string> $members UIDs */
    public static function group(string $name, array $members, string $uid = ''): string
    {
        $lines = [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'PRODID:-//Apple Inc.//iOS 26.1//EN',
            "N:{$name};;;;",
            "FN:{$name}",
            'X-ADDRESSBOOKSERVER-KIND:group',
            ...array_map(fn (string $member) => "X-ADDRESSBOOKSERVER-MEMBER:urn:uuid:{$member}", $members),
            'UID:'.($uid === '' ? 'group-'.md5($name) : $uid),
            'END:VCARD',
        ];

        return implode("\r\n", $lines)."\r\n";
    }

    public function fake(): self
    {
        Http::fake(fn (Request $request) => $this->answer($request));

        return $this;
    }

    public function addressBook(): string
    {
        return "{$this->home}card/";
    }

    protected function answer(Request $request): mixed
    {
        $step = $this->step($request);

        $this->asked[] = $step;

        if (isset($this->fail[$step])) {
            return Http::response('', $this->fail[$step]);
        }

        return Http::response($this->body($step), 207, ['Content-Type' => 'text/xml; charset=utf-8']);
    }

    protected function step(Request $request): string
    {
        $url = $request->url();

        $withoutPort = fn (string $url) => str_replace(':443/', '/', $url);

        return match (true) {
            $request->method() === 'PROPFIND' && $url === 'https://contacts.icloud.com/' => 'root',
            $request->method() === 'PROPFIND' && $url === "https://contacts.icloud.com{$this->principal}" => 'principal',
            $request->method() === 'PROPFIND' && $url === $withoutPort($this->home) => 'home',
            $request->method() === 'PROPFIND' && $url === $withoutPort($this->oldHome) => 'old home',
            $request->method() === 'REPORT' && $url === $withoutPort($this->addressBook()) && str_contains($request->body(), 'X-ADDRESSBOOKSERVER-KIND') => 'groups',
            $request->method() === 'REPORT' && $url === $withoutPort($this->addressBook()) && str_contains($request->body(), 'BDAY') => 'cards',
            default => "unknown {$request->method()} {$url}",
        };
    }

    protected function body(string $step): string
    {
        return match ($step) {
            'root' => $this->multistatus([['/', "<current-user-principal><href>{$this->principal}</href></current-user-principal>", '']]),
            'principal' => $this->multistatus([[$this->principal, "<addressbook-home-set xmlns=\"urn:ietf:params:xml:ns:carddav\"><href xmlns=\"DAV:\">{$this->home}</href></addressbook-home-set>", '']]),
            'home' => $this->multistatus([
                [parse_url($this->home, PHP_URL_PATH), '<resourcetype><collection/></resourcetype>', '<getctag xmlns="http://calendarserver.org/ns/"/>'],
                [parse_url($this->addressBook(), PHP_URL_PATH), '<resourcetype><collection/><addressbook xmlns="urn:ietf:params:xml:ns:carddav"/></resourcetype>'."<getctag xmlns=\"http://calendarserver.org/ns/\">{$this->ctag}</getctag>", ''],
            ]),
            'groups' => $this->cardsAnswer($this->groups),
            'cards' => $this->cardsAnswer($this->cards),
            default => '',
        };
    }

    /** @param array<int, string> $cards */
    protected function cardsAnswer(array $cards): string
    {
        return $this->multistatus(array_map(fn (string $card, int $index) => [
            parse_url($this->addressBook(), PHP_URL_PATH)."card-{$index}.vcf",
            '<getetag>"etag-'.$index.'"</getetag><address-data xmlns="urn:ietf:params:xml:ns:carddav">'.htmlspecialchars($card, ENT_XML1).'</address-data>',
            '',
        ], $cards, array_keys($cards)));
    }

    /** @param array<int, array{string, string, string}> $responses href, found properties, missing properties */
    protected function multistatus(array $responses): string
    {
        $body = collect($responses)->map(fn (array $response) => '<response>'
            ."<href>{$response[0]}</href>"
            ."<propstat><prop>{$response[1]}</prop><status>HTTP/1.1 200 OK</status></propstat>"
            .($response[2] === '' ? '' : "<propstat><prop>{$response[2]}</prop><status>HTTP/1.1 404 Not Found</status></propstat>")
            .'</response>')->implode('');

        return '<?xml version="1.0" encoding="UTF-8"?>'."<multistatus xmlns=\"DAV:\">{$body}</multistatus>";
    }
}
