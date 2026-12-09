<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * iCloud's CardDAV server for tests, in the shapes measured on a real account: the principal
 * on contacts.icloud.com, the address book home on a partition host, one address book, and
 * the reports of the lists and of the cards with a birthday. Every person is invented. A step
 * in `$fail` answers with that status instead.
 */
class FakeICloud
{
    /** @var array<int, string> group cards */
    public array $groups = [];

    /** @var array<int, string> cards with a birthday */
    public array $cards = [];

    /** @var array<string, int> by step: root, principal, home, groups, cards */
    public array $fail = [];

    /** @var array<int, string> the steps asked, in order */
    public array $asked = [];

    public static function card(string $uid, string $fullName, string $name, ?string $birthday = null, string $extra = ''): string
    {
        return implode("\r\n", array_filter([
            'BEGIN:VCARD',
            'VERSION:3.0',
            "N:{$name}",
            "FN:{$fullName}",
            $birthday === null ? null : (str_contains($birthday, ':') ? "BDAY{$birthday}" : "BDAY;VALUE=date:{$birthday}"),
            $extra,
            "UID:{$uid}",
            'END:VCARD',
        ]))."\r\n";
    }

    /** @param array<int, string> $members UIDs */
    public static function group(string $name, array $members): string
    {
        return implode("\r\n", [
            'BEGIN:VCARD',
            'VERSION:3.0',
            "FN:{$name}",
            'X-ADDRESSBOOKSERVER-KIND:group',
            ...array_map(fn (string $member) => "X-ADDRESSBOOKSERVER-MEMBER:urn:uuid:{$member}", $members),
            'UID:group-'.md5($name),
            'END:VCARD',
        ])."\r\n";
    }

    public function fake(): self
    {
        Http::fake(function (Request $request) {
            $step = match (true) {
                $request->url() === 'https://contacts.icloud.com/' => 'root',
                $request->url() === 'https://contacts.icloud.com/123456/principal/' => 'principal',
                $request->url() === 'https://p42-contacts.icloud.com/123456/carddavhome/' => 'home',
                str_contains($request->body(), 'X-ADDRESSBOOKSERVER-KIND') => 'groups',
                default => 'cards',
            };

            $this->asked[] = $step;

            return isset($this->fail[$step])
                ? Http::response('', $this->fail[$step])
                : Http::response($this->answer($step), 207, ['Content-Type' => 'text/xml; charset=utf-8']);
        });

        return $this;
    }

    protected function answer(string $step): string
    {
        $responses = match ($step) {
            'root' => '<response><href>/</href><propstat><prop><current-user-principal><href>/123456/principal/</href></current-user-principal></prop><status>HTTP/1.1 200 OK</status></propstat></response>',
            'principal' => '<response><href>/123456/principal/</href><propstat><prop><addressbook-home-set xmlns="urn:ietf:params:xml:ns:carddav"><href xmlns="DAV:">https://p42-contacts.icloud.com:443/123456/carddavhome/</href></addressbook-home-set></prop><status>HTTP/1.1 200 OK</status></propstat></response>',
            'home' => '<response><href>/123456/carddavhome/</href><propstat><prop><resourcetype><collection/></resourcetype></prop><status>HTTP/1.1 200 OK</status></propstat></response>'
                .'<response><href>/123456/carddavhome/card/</href><propstat><prop><resourcetype><collection/><addressbook xmlns="urn:ietf:params:xml:ns:carddav"/></resourcetype></prop><status>HTTP/1.1 200 OK</status></propstat></response>',
            'groups', 'cards' => collect($step === 'groups' ? $this->groups : $this->cards)
                ->map(fn (string $card, int $index) => "<response><href>/123456/carddavhome/card/{$index}.vcf</href><propstat><prop>"
                    .'<address-data xmlns="urn:ietf:params:xml:ns:carddav">'.htmlspecialchars($card, ENT_XML1).'</address-data>'
                    .'</prop><status>HTTP/1.1 200 OK</status></propstat></response>')
                ->implode(''),
        };

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?><multistatus xmlns=\"DAV:\">{$responses}</multistatus>";
    }
}
