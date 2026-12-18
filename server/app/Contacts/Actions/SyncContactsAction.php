<?php

namespace App\Contacts\Actions;

use App\Contacts\ContactsException;
use App\Models\ContactBirthday;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Sabre\VObject\Component\VCard;
use Sabre\VObject\Reader;
use SensitiveParameter;
use SimpleXMLElement;

/*
 * Replaces the stored birthdays of one iCloud account with those of the members of the lists
 * `contacts.list` and `contacts.family_list` of config.yaml, read over CardDAV
 * (docs/ARCHITECTURE.md section 6). When anything fails, the stored birthdays stay. The last
 * sync and the last error are kept in the cache for the status page.
 */
class SyncContactsAction
{
    /**
     * @param  array{number: int, username: ?string, app_password: ?string}  $account
     * @return int the number of birthdays stored
     */
    public function execute(#[SensitiveParameter] array $account): int
    {
        try {
            $birthdays = $this->birthdays($account);
        } catch (ContactsException $exception) {
            Cache::forever("contacts:{$account['number']}", [...$this->status($account['number']), 'error' => $exception->getMessage(), 'failed_at' => now()->toIso8601String()]);

            throw $exception;
        }

        DB::transaction(function () use ($account, $birthdays) {
            ContactBirthday::query()->where('account', $account['number'])->delete();

            ContactBirthday::query()->insert($birthdays->map(fn (array $birthday) => ['account' => $account['number'], ...$birthday])->all());
        });

        Cache::forever("contacts:{$account['number']}", ['synced_at' => now()->toIso8601String(), 'error' => null, 'failed_at' => null]);

        return $birthdays->count();
    }

    /** @return array{synced_at: ?string, error: ?string, failed_at: ?string} */
    public function status(int $number): array
    {
        return Cache::get("contacts:{$number}", ['synced_at' => null, 'error' => null, 'failed_at' => null]);
    }

    /**
     * @param  array{number: int, username: ?string, app_password: ?string}  $account
     * @return Collection<int, array{first_name: string, full_name: string, month: int, day: int, year: ?int, family: bool}>
     */
    protected function birthdays(#[SensitiveParameter] array $account): Collection
    {
        if (blank($account['username']) || blank($account['app_password'])) {
            throw new ContactsException("ICLOUD_{$account['number']}_USERNAME and ICLOUD_{$account['number']}_APP_PASSWORD must both be set in the environment.");
        }

        $list = trim((string) config('frame.contacts.list'));
        $familyList = trim((string) config('frame.contacts.family_list'));

        if ($list === '' && $familyList === '') {
            throw new ContactsException('Set contacts.list and contacts.family_list in config.yaml to the names of the lists in Contacts.');
        }

        $http = Http::withBasicAuth($account['username'], $account['app_password'])->connectTimeout(10)->timeout(30);

        $root = 'https://contacts.icloud.com/';
        $principal = $this->url($root, $this->find($this->propfind($http, $root, '<d:current-user-principal/>', 0), '//d:current-user-principal/d:href'));
        $home = $this->url($principal, $this->find($this->propfind($http, $principal, '<c:addressbook-home-set/>', 0), '//c:addressbook-home-set/d:href'));
        $book = $this->url($home, $this->find($this->propfind($http, $home, '<d:resourcetype/>', 1), '//d:response[d:propstat/d:prop/d:resourcetype/c:addressbook]/d:href'));

        $groups = $this->cards($http, $book, '<c:prop-filter name="X-ADDRESSBOOKSERVER-KIND"><c:text-match collation="i;unicode-casemap" match-type="equals">group</c:text-match></c:prop-filter>');

        $listMembers = $this->members($groups, $list);
        $familyMembers = $this->members($groups, $familyList);

        if ($listMembers === null && $familyMembers === null) {
            throw new ContactsException("This account has no list named \"{$list}\" or \"{$familyList}\". Check the names under contacts: in config.yaml against the lists in Contacts.");
        }

        return collect($this->cards($http, $book, '<c:prop-filter name="BDAY"/>'))
            ->filter(fn (VCard $card) => isset($card->UID))
            ->unique(fn (VCard $card) => (string) $card->UID)
            ->map(fn (VCard $card) => $this->birthday($card, in_array((string) $card->UID, $listMembers ?? [], true), in_array((string) $card->UID, $familyMembers ?? [], true)))
            ->filter()
            ->values();
    }

    /**
     * @param  array<int, VCard>  $groups
     * @return ?array<int, string> the UIDs of the members of every list with this name, or null without such a list
     */
    protected function members(array $groups, string $name): ?array
    {
        $lists = array_filter($groups, fn (VCard $group) => $name !== '' && mb_strtolower(trim((string) $group->FN)) === mb_strtolower($name));

        if ($lists === []) {
            return null;
        }

        return collect($lists)
            ->flatMap(fn (VCard $group) => $group->select('X-ADDRESSBOOKSERVER-MEMBER'))
            ->map(fn ($member) => preg_replace('/^urn:uuid:/i', '', trim((string) $member)))
            ->all();
    }

    /** @return ?array{first_name: string, full_name: string, month: int, day: int, year: ?int, family: bool} */
    protected function birthday(VCard $card, bool $inList, bool $inFamily): ?array
    {
        if (! $inList && ! $inFamily) {
            return null;
        }

        if (preg_match('/^(?:(\d{4})|--)-?(\d{2})-?(\d{2})/', trim((string) $card->BDAY), $date) !== 1) {
            return null;
        }

        [, $year, $month, $day] = $date;

        $omitted = (string) ($card->BDAY['X-APPLE-OMIT-YEAR'] ?? '');

        $year = in_array($year, ['', '1604', $omitted], true) ? null : (int) $year;

        if (! checkdate((int) $month, (int) $day, $year ?? 2000)) {
            return null;
        }

        $name = $card->N?->getParts() ?? [];
        $fullName = trim((string) $card->FN) ?: trim(($name[1] ?? '').' '.($name[0] ?? '')) ?: trim(explode(';', (string) $card->ORG)[0]);

        $firstName = match (true) {
            mb_strtoupper(trim((string) $card->{'X-ABSHOWAS'})) === 'COMPANY' => $fullName,
            trim($name[1] ?? '') !== '' => trim($name[1]),
            default => explode(' ', $fullName)[0],
        };

        return [
            'first_name' => $firstName,
            'full_name' => $fullName,
            'month' => (int) $month,
            'day' => (int) $day,
            'year' => $year,
            'family' => $inFamily,
        ];
    }

    /** @return array<int, VCard> the cards that match the filter; a card that cannot be read is left out */
    protected function cards(PendingRequest $http, string $book, string $filter): array
    {
        $answer = $this->request($http, 'REPORT', $book, 1, '<c:addressbook-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:carddav">'
            .'<d:prop><d:getetag/><c:address-data/></d:prop>'
            ."<c:filter>{$filter}</c:filter>"
            .'</c:addressbook-query>');

        return collect($answer->xpath('//c:address-data'))
            ->map(fn (SimpleXMLElement $card) => rescue(fn () => Reader::read((string) $card, Reader::OPTION_FORGIVING), report: false))
            ->filter()
            ->all();
    }

    protected function propfind(PendingRequest $http, string $url, string $property, int $depth): SimpleXMLElement
    {
        return $this->request($http, 'PROPFIND', $url, $depth, "<d:propfind xmlns:d=\"DAV:\" xmlns:c=\"urn:ietf:params:xml:ns:carddav\"><d:prop>{$property}</d:prop></d:propfind>");
    }

    /** The password only goes to Apple: every request must go to a host under icloud.com over HTTPS. */
    protected function request(PendingRequest $http, string $method, string $url, int $depth, string $body): SimpleXMLElement
    {
        if (preg_match('~^https://([a-z0-9-]+\.)*icloud\.com(:443)?/~i', $url) !== 1) {
            throw new ContactsException('iCloud pointed to a host that is not an iCloud host. The password is never sent there.');
        }

        try {
            $response = (clone $http)->withHeaders(['Depth' => (string) $depth])
                ->withBody('<?xml version="1.0" encoding="utf-8"?>'.$body, 'application/xml; charset=utf-8')
                ->send($method, $url);
        } catch (ConnectionException) {
            throw new ContactsException('iCloud contacts cannot be reached.');
        }

        if ($response->status() === 401) {
            throw new ContactsException('iCloud refused the app-specific password (HTTP 401). It may have been revoked, or the Apple ID is wrong. Make a new app-specific password at account.apple.com.');
        }

        $xml = $response->status() === 207 ? @simplexml_load_string($response->body()) : false;

        if ($xml === false) {
            throw new ContactsException("iCloud answered HTTP {$response->status()} instead of the expected contacts.");
        }

        $xml->registerXPathNamespace('d', 'DAV:');
        $xml->registerXPathNamespace('c', 'urn:ietf:params:xml:ns:carddav');

        return $xml;
    }

    protected function find(SimpleXMLElement $xml, string $path): string
    {
        $found = trim((string) ($xml->xpath($path)[0] ?? ''));

        if ($found === '') {
            throw new ContactsException('iCloud gave an unexpected answer while looking for the address book.');
        }

        return $found;
    }

    /** An href is a path on the host of the URL it came from, or a whole URL. */
    protected function url(string $base, string $href): string
    {
        if (str_starts_with($href, 'https://') || str_starts_with($href, 'http://')) {
            return $href;
        }

        return preg_replace('~^(https?://[^/]+).*$~', '$1', $base).'/'.ltrim($href, '/');
    }
}
