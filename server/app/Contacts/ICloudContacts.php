<?php

namespace App\Contacts;

/*
 * iCloud's contacts over CardDAV, and every assumption this application makes about the
 * server. Nothing else sends a request to it. Checked against an iCloud account in
 * December 2026 (docs/ARCHITECTURE.md section 7).
 *
 * - Discovery: `PROPFIND https://contacts.icloud.com/` (Depth 0) for current-user-principal
 *   gives `/<dsid>/principal/` on the same host. `PROPFIND` of the principal for
 *   addressbook-home-set gives an absolute URL on the account's partition host, such as
 *   `https://p123-contacts.icloud.com:443/<dsid>/carddavhome/`. The partition differs per
 *   account and can change, so the home is cached and discovery runs again when the cached
 *   home answers 401, 403 or 404.
 * - `PROPFIND` of the home (Depth 1) lists one address book (`.../carddavhome/card/`, without
 *   a display name) with its getctag.
 * - The address book advertises only sync-collection and addressbook-multiget, but an
 *   addressbook-query `REPORT` works. A request for a subset of the card is ignored: whole
 *   cards come back. A filter on a property works: `prop-filter name="BDAY"` returns exactly
 *   the cards with a birthday (81 of 205 cards, 88 KB, under a second), and a text-match of
 *   `group` on X-ADDRESSBOOKSERVER-KIND exactly the group cards (4 cards, 7 KB).
 * - A missing and a wrong password both answer 401 with an empty body, so a revoked password
 *   looks the same as a typo.
 */
class ICloudContacts
{
    public function __construct(protected CardDavClient $client) {}

    /**
     * The address book, from the cached home when there is one, else by discovery. When the
     * cached home answers 401, 403 or 404, discovery runs once more.
     *
     * @throws ContactsException
     */
    public function addressBook(ICloudAccount $account, ?string $cachedHome): AddressBook
    {
        if ($cachedHome === null) {
            return $this->inHome($account, $this->discoverHome($account));
        }

        try {
            return $this->inHome($account, $cachedHome);
        } catch (ContactsException $exception) {
            if (! in_array($exception->status, [401, 403, 404], true)) {
                throw $exception;
            }

            return $this->inHome($account, $this->discoverHome($account));
        }
    }

    /**
     * @return array<int, VCard> the lists of the address book
     *
     * @throws ContactsException
     */
    public function groups(ICloudAccount $account, AddressBook $addressBook): array
    {
        $filter = '<c:prop-filter name="X-ADDRESSBOOKSERVER-KIND"><c:text-match collation="i;unicode-casemap" match-type="equals">group</c:text-match></c:prop-filter>';

        return array_values(array_filter(
            $this->cards($account, $addressBook, $filter, 'the lists'),
            fn (VCard $card) => $card->isGroup,
        ));
    }

    /**
     * @return array<int, VCard> the cards with a birthday, without the lists
     *
     * @throws ContactsException
     */
    public function cardsWithBirthday(ICloudAccount $account, AddressBook $addressBook): array
    {
        return array_values(array_filter(
            $this->cards($account, $addressBook, '<c:prop-filter name="BDAY"/>', 'the cards with a birthday'),
            fn (VCard $card) => ! $card->isGroup,
        ));
    }

    /** @throws ContactsException */
    protected function discoverHome(ICloudAccount $account): string
    {
        $root = 'https://contacts.icloud.com/';

        $principal = $this->client->propfind($account, $root, $this->propfind('<d:current-user-principal/>'), 0, 'the account')[0] ?? null;

        $principalUrl = $principal?->href('current-user-principal');

        if ($principalUrl === null) {
            throw ContactsException::unexpectedAnswer('the account', 'no current-user-principal.');
        }

        $principalUrl = $this->resolve($root, $principalUrl);

        $home = $this->client->propfind($account, $principalUrl, $this->propfind('<c:addressbook-home-set/>'), 0, 'the address book home')[0] ?? null;

        $homeUrl = $home?->href('addressbook-home-set');

        if ($homeUrl === null) {
            throw ContactsException::unexpectedAnswer('the address book home', 'no addressbook-home-set.');
        }

        return $this->resolve($principalUrl, $homeUrl);
    }

    /** @throws ContactsException */
    protected function inHome(ICloudAccount $account, string $home): AddressBook
    {
        $responses = $this->client->propfind($account, $home, $this->propfind('<d:resourcetype/><cs:getctag/>'), 1, 'the address books');

        foreach ($responses as $response) {
            if ($response->contains('resourcetype', 'addressbook')) {
                return new AddressBook($home, $this->resolve($home, $response->href), $response->text('getctag'));
            }
        }

        throw ContactsException::unexpectedAnswer('the address books', 'the home holds no address book.');
    }

    /**
     * @return array<int, VCard>
     *
     * @throws ContactsException
     */
    protected function cards(ICloudAccount $account, AddressBook $addressBook, string $filter, string $what): array
    {
        $query = '<?xml version="1.0" encoding="utf-8"?>'
            .'<c:addressbook-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:carddav">'
            .'<d:prop><d:getetag/><c:address-data/></d:prop>'
            ."<c:filter>{$filter}</c:filter>"
            .'</c:addressbook-query>';

        return collect($this->client->report($account, $addressBook->url, $query, $what))
            ->map(fn (DavResponse $response) => $response->text('address-data'))
            ->filter()
            ->map(fn (string $card) => VCard::parse($card))
            ->values()
            ->all();
    }

    protected function propfind(string $properties): string
    {
        return '<?xml version="1.0" encoding="utf-8"?>'
            .'<d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:carddav" xmlns:cs="http://calendarserver.org/ns/">'
            ."<d:prop>{$properties}</d:prop>"
            .'</d:propfind>';
    }

    /** An href may be a path on the host of the URL it came from, or a full URL. */
    protected function resolve(string $base, string $href): string
    {
        if (preg_match('#^https?://#i', $href) === 1) {
            return $href;
        }

        $parts = parse_url($base);

        $port = isset($parts['port']) ? ":{$parts['port']}" : '';

        return "{$parts['scheme']}://{$parts['host']}{$port}/".ltrim($href, '/');
    }
}
