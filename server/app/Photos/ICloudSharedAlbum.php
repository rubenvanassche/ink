<?php

namespace App\Photos;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/*
 * Reads an iCloud shared album through its public link (https://photos.icloud.com/shared/
 * album/<code>), the way the album's web page does: CloudKit web services of the container
 * com.apple.photos.cloud, without a sign in. This is not an official API; every assumption
 * about it lives here. Measured in December 2026:
 *
 * - `POST ckdatabasews.icloud.com/.../public/records/resolve` with the code as `shortGUIDs`
 *   gives the album name (`share.fields["cloudkit.title"]`), its zone, the partition host and
 *   an anonymous token valid for 20 minutes. An unknown code answers 200 with
 *   `serverErrorCode: NOT_FOUND` in the result.
 * - `POST <partition>/.../shared/records/query?publicAccessAuthToken=<token>` lists the album
 *   with the record type `CPLAssetAndMasterByAddedDate`: per photo a `CPLAsset` (its record
 *   name is the stable id of the photo in the album) and the `CPLMaster` it points to
 *   (`masterRef`), whose record name is the checksum of the original file. `startRank` counts
 *   photos, `resultsLimit` counts records (two per photo), and `continuationMarker` is set
 *   while more follow. `HyperionIndexCountLookup` counts the items of the album.
 * - Only `Content-Type: text/plain` is required (the query answers 401 without it).
 * - A master has the original (HEIC from an iPhone, or JPEG) and JPEG renditions: `resJPEGMed`
 *   (2048 pixels on the long side, already turned upright) and `resJPEGThumb`. The
 *   `downloadURL` holds a `${f}` for a file name and expires about 15 minutes after the
 *   listing. A video has `dataClassType` 2 on the master and a `duration` on the asset. A
 *   live photo is a photo with an extra video (`resOriginalVidCompl`), which is ignored.
 *
 * Unverified: `resJPEGFull` on an edited asset or on a master, and how a video and a revoked
 * link look in a real album.
 */
class ICloudSharedAlbum implements SharedAlbumReader
{
    protected const string Database = 'database/1/com.apple.photos.cloud/production';

    protected const string UserAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    public function __construct(protected int $timeout) {}

    public static function fromConfig(): self
    {
        return new self(config('services.icloud.timeout'));
    }

    public function read(string $link): AlbumListing
    {
        $code = AlbumLink::code($link);

        if ($code === null) {
            throw PhotosException::invalidLink();
        }

        $share = $this->resolve($code);

        $count = $this->count($share);

        $records = $this->records($share);

        $assets = collect($records)->filter(fn (array $record) => ($record['recordType'] ?? null) === 'CPLAsset');
        $masters = collect($records)->filter(fn (array $record) => ($record['recordType'] ?? null) === 'CPLMaster')->keyBy('recordName');

        if ($assets->isEmpty()) {
            throw PhotosException::empty();
        }

        if ($count !== null && $assets->count() < $count) {
            throw PhotosException::incomplete($assets->count(), $count);
        }

        $photos = [];
        $videos = 0;
        $unreadable = 0;

        foreach ($assets as $asset) {
            $master = $masters->get($asset['fields']['masterRef']['value']['recordName'] ?? '');

            if ($master === null) {
                throw PhotosException::unexpectedAnswer('the photos of the album', 'a photo without its original.');
            }

            if ($this->isHiddenOrDeleted($asset)) {
                continue;
            }

            if ($this->isVideo($asset, $master)) {
                $videos++;

                continue;
            }

            $photo = $this->photo($asset, $master);

            if ($photo === null) {
                $unreadable++;

                continue;
            }

            $photos[] = $photo;
        }

        return new AlbumListing($share['name'], $photos, $videos, $unreadable);
    }

    public function download(AlbumPhoto $photo, string $path): void
    {
        $host = (string) parse_url($photo->url, PHP_URL_HOST);

        if (! $this->isAppleHost($photo->url, ['icloud-content.com', 'icloud.com'])) {
            throw PhotosException::foreignHost($host);
        }

        File::ensureDirectoryExists(dirname($path));

        $temporary = "{$path}.".getmypid().'.part';

        try {
            $response = Http::withUserAgent(self::UserAgent)
                ->sink($temporary)
                ->connectTimeout(10)
                ->timeout(max($this->timeout, 120))
                ->get(str_replace('${f}', 'photo.jpg', $photo->url));
        } catch (ConnectionException $exception) {
            File::delete($temporary);

            throw PhotosException::unreachable($host, $exception->getMessage());
        }

        if (! $response->successful()) {
            File::delete($temporary);

            throw PhotosException::downloadFailed("HTTP {$response->status()}. The download link may have expired; the next sync tries again.");
        }

        $size = @filesize($temporary);

        if ($size !== $photo->bytes) {
            File::delete($temporary);

            throw PhotosException::downloadFailed("iCloud sent {$size} bytes instead of {$photo->bytes}.");
        }

        $image = @getimagesize($temporary);

        if ($image === false || $image['mime'] !== 'image/jpeg') {
            File::delete($temporary);

            throw PhotosException::downloadFailed('the file is not a JPEG.');
        }

        File::move($temporary, $path);
    }

    /** @return array{name: string, zone: array<string, mixed>, partition: string, token: string} */
    protected function resolve(string $code): array
    {
        $response = $this->post('https://ckdatabasews.icloud.com/'.self::Database.'/public/records/resolve', ['shortGUIDs' => [['value' => $code]]], 'the album');

        $result = $response->json('results.0');

        if (! is_array($result)) {
            throw PhotosException::unexpectedAnswer('the album', 'no result.');
        }

        if (in_array($result['serverErrorCode'] ?? null, ['NOT_FOUND', 'BAD_REQUEST', 'ZONE_NOT_FOUND'], true)) {
            throw PhotosException::albumNotFound();
        }

        if (($result['requireAppleLogin'] ?? false) === true) {
            throw PhotosException::signInRequired();
        }

        $access = $result['anonymousPublicAccess'] ?? null;

        if (! is_array($access) || ! isset($access['token'], $access['databasePartition'], $result['zoneID'])) {
            throw isset($result['serverErrorCode'])
                ? PhotosException::failed('the album', $response->status(), $result['serverErrorCode'])
                : PhotosException::unexpectedAnswer('the album', 'no public access. Turn on "Public Website" for the album in the Photos app.');
        }

        $partition = rtrim(preg_replace('/:443$/', '', $access['databasePartition']), '/');

        if (! $this->isAppleHost($partition, ['icloud.com'])) {
            throw PhotosException::foreignHost((string) parse_url($partition, PHP_URL_HOST));
        }

        return [
            'name' => (string) ($result['share']['fields']['cloudkit.title']['value'] ?? 'Album'),
            'zone' => $result['zoneID'],
            'partition' => $partition,
            'token' => $access['token'],
        ];
    }

    /** @param array{zone: array<string, mixed>, partition: string, token: string} $share */
    protected function count(array $share): ?int
    {
        $response = $this->query($share, [
            'query' => [
                'recordType' => 'HyperionIndexCountLookup',
                'filterBy' => [['fieldName' => 'indexCountID', 'comparator' => 'IN', 'fieldValue' => ['value' => ['CPLAssetByAddedDate'], 'type' => 'STRING_LIST']]],
            ],
            'zoneID' => $share['zone'],
        ], 'the number of photos');

        $count = $response->json('records.0.fields.itemCount.value');

        return is_int($count) ? $count : null;
    }

    /**
     * @param  array{zone: array<string, mixed>, partition: string, token: string}  $share
     * @return array<int, array<string, mixed>>
     */
    protected function records(array $share): array
    {
        $records = [];
        $start = 0;

        for ($page = 0; $page < 200; $page++) {
            $response = $this->query($share, [
                'query' => [
                    'recordType' => 'CPLAssetAndMasterByAddedDate',
                    'filterBy' => [
                        ['fieldName' => 'direction', 'comparator' => 'EQUALS', 'fieldValue' => ['value' => 'ASCENDING', 'type' => 'STRING']],
                        ['fieldName' => 'startRank', 'comparator' => 'EQUALS', 'fieldValue' => ['value' => $start, 'type' => 'INT64']],
                    ],
                ],
                'zoneID' => $share['zone'],
                'resultsLimit' => 200,
            ], 'the photos of the album');

            $pageRecords = $response->json('records');

            if (! is_array($pageRecords)) {
                throw PhotosException::unexpectedAnswer('the photos of the album', 'no records.');
            }

            $assets = collect($pageRecords)->where('recordType', 'CPLAsset')->count();

            $records = [...$records, ...$pageRecords];

            if ($assets === 0 || $response->json('continuationMarker') === null) {
                return $records;
            }

            $start += $assets;
        }

        throw PhotosException::unexpectedAnswer('the photos of the album', 'the listing does not end.');
    }

    /**
     * @param  array{partition: string, token: string}  $share
     * @param  array<string, mixed>  $body
     */
    protected function query(array $share, array $body, string $what): Response
    {
        $query = http_build_query(['remapEnums' => 'true', 'getCurrentSyncToken' => 'true', 'publicAccessAuthToken' => $share['token']]);

        return $this->post("{$share['partition']}/".self::Database."/shared/records/query?{$query}", $body, $what);
    }

    /** @param array<string, mixed> $body */
    protected function post(string $url, array $body, string $what): Response
    {
        try {
            $response = Http::withUserAgent(self::UserAgent)
                ->withBody(json_encode($body), 'text/plain')
                ->connectTimeout(10)
                ->timeout($this->timeout)
                ->post($url);
        } catch (ConnectionException $exception) {
            throw PhotosException::unreachable((string) parse_url($url, PHP_URL_HOST), $exception->getMessage());
        }

        if (! $response->successful()) {
            throw PhotosException::failed($what, $response->status(), $response->json('serverErrorCode'));
        }

        if (! is_array($response->json())) {
            throw PhotosException::unexpectedAnswer($what, 'the answer is not JSON.');
        }

        return $response;
    }

    /** @param array<string, mixed> $asset */
    protected function isHiddenOrDeleted(array $asset): bool
    {
        if (($asset['deleted'] ?? false) === true) {
            return true;
        }

        if (($asset['fields']['isHidden']['value'] ?? 0) !== 0) {
            return true;
        }

        return ($asset['fields']['trashReason']['value'] ?? 0) !== 0;
    }

    /**
     * @param  array<string, mixed>  $asset
     * @param  array<string, mixed>  $master
     */
    protected function isVideo(array $asset, array $master): bool
    {
        if (($master['fields']['dataClassType']['value'] ?? 1) !== 1) {
            return true;
        }

        return ($asset['fields']['duration']['value'] ?? 0) > 0;
    }

    /**
     * The largest upright JPEG: the edit of an edited photo, else the original when it is a
     * JPEG without a turn in its EXIF data (the dithering does not read EXIF orientation),
     * else the full size JPEG iCloud made, else the medium one (2048 pixels).
     *
     * @param  array<string, mixed>  $asset
     * @param  array<string, mixed>  $master
     */
    protected function photo(array $asset, array $master): ?AlbumPhoto
    {
        $fields = $master['fields'];

        $isUprightJpeg = ($fields['resOriginalFileType']['value'] ?? null) === 'public.jpeg'
            && in_array($fields['originalOrientation']['value'] ?? 1, [0, 1], true);

        $candidates = [
            ['jpeg-full', $asset['fields'], 'resJPEGFull'],
            ...($isUprightJpeg ? [['original', $fields, 'resOriginal']] : []),
            ['jpeg-full', $fields, 'resJPEGFull'],
            ['jpeg-medium', $fields, 'resJPEGMed'],
        ];

        foreach ($candidates as [$rendition, $source, $prefix]) {
            $resource = $source["{$prefix}Res"]['value'] ?? null;

            if (! is_array($resource) || ! isset($resource['downloadURL'], $resource['fileChecksum'])) {
                continue;
            }

            if ($prefix !== 'resOriginal' && ($source["{$prefix}FileType"]['value'] ?? 'public.jpeg') !== 'public.jpeg') {
                continue;
            }

            return new AlbumPhoto(
                id: $asset['recordName'],
                fingerprint: $master['recordName'],
                rendition: $rendition,
                checksum: $resource['fileChecksum'],
                url: $resource['downloadURL'],
                bytes: (int) ($resource['size'] ?? 0),
                width: (int) ($source["{$prefix}Width"]['value'] ?? 0),
                height: (int) ($source["{$prefix}Height"]['value'] ?? 0),
                takenAt: $this->moment($asset['fields']['assetDate']['value'] ?? $fields['originalCreationDate']['value'] ?? null),
            );
        }

        return null;
    }

    protected function moment(mixed $milliseconds): ?CarbonImmutable
    {
        return is_int($milliseconds) ? CarbonImmutable::createFromTimestampMsUTC($milliseconds) : null;
    }

    /** @param array<int, string> $domains */
    protected function isAppleHost(string $url, array $domains): bool
    {
        $parts = parse_url($url);

        if (($parts['scheme'] ?? null) !== 'https') {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        return collect($domains)->contains(fn (string $domain) => $host === $domain || str_ends_with($host, ".{$domain}"));
    }
}
