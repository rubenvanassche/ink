<?php

namespace App\Photos;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/*
 * Reads an iCloud shared album through its public link, the way the album's web page does
 * (CloudKit web services, no sign in). This is not an official API; docs/ARCHITECTURE.md
 * section 9 describes what was measured.
 */
class ICloudSharedAlbum
{
    protected const string Database = 'database/1/com.apple.photos.cloud/production';

    /**
     * Every photo of the album with its medium JPEG (2048 pixels on the long side, upright).
     *
     * @return array{name: string, photos: array<int, AlbumPhoto>}
     */
    public function read(string $link): array
    {
        $share = $this->post('https://ckdatabasews.icloud.com/'.self::Database.'/public/records/resolve', [
            'shortGUIDs' => [['value' => AlbumLink::code($link)]],
        ])->json('results.0');

        if (($share['serverErrorCode'] ?? null) === 'NOT_FOUND') {
            throw new PhotosException('iCloud does not know this album link. The album may have been deleted, its public website turned off in the Photos app, or the link in config.yaml is mistyped.');
        }

        if (! isset($share['anonymousPublicAccess']['token'], $share['anonymousPublicAccess']['databasePartition'], $share['zoneID'])) {
            throw new PhotosException('iCloud gives no public access to this album. Turn on "Public Website" for the album in the Photos app.');
        }

        $records = $this->records($share);

        $masters = collect($records)->where('recordType', 'CPLMaster')->keyBy('recordName');

        $photos = collect($records)
            ->where('recordType', 'CPLAsset')
            ->map(fn (array $asset) => $this->photo($asset, $masters->get($asset['fields']['masterRef']['value']['recordName'] ?? '')))
            ->filter()
            ->values()
            ->all();

        if ($photos === []) {
            throw new PhotosException('iCloud listed no photos in this album. The photos of the last sync stay; to stop showing the album, remove it from photos.albums in config.yaml.');
        }

        return ['name' => (string) ($share['share']['fields']['cloudkit.title']['value'] ?? 'Album'), 'photos' => $photos];
    }

    /** Downloads the photo to `$path`, complete or not at all. */
    public function download(AlbumPhoto $photo, string $path): void
    {
        File::ensureDirectoryExists(dirname($path));

        $partial = "{$path}.part";

        try {
            $response = Http::sink($partial)->connectTimeout(10)->timeout(120)->get(str_replace('${f}', 'photo.jpg', $photo->url));
        } catch (ConnectionException) {
            File::delete($partial);

            throw new PhotosException('A photo could not be downloaded: iCloud cannot be reached.');
        }

        $problem = match (true) {
            $response->failed() => "iCloud answered HTTP {$response->status()}.",
            $photo->bytes > 0 && filesize($partial) !== $photo->bytes => 'the download is incomplete.',
            (@getimagesize($partial)['mime'] ?? null) !== 'image/jpeg' => 'the file is not a JPEG.',
            default => null,
        };

        if ($problem !== null) {
            File::delete($partial);

            throw new PhotosException("A photo could not be downloaded: {$problem} The next sync tries again.");
        }

        File::move($partial, $path);
    }

    /**
     * Two records per photo: a CPLAsset (the photo in the album) and the CPLMaster it points to.
     *
     * @param  array<string, mixed>  $share
     * @return array<int, array<string, mixed>>
     */
    protected function records(array $share): array
    {
        $partition = rtrim(str_replace(':443', '', $share['anonymousPublicAccess']['databasePartition']), '/');

        $url = "{$partition}/".self::Database.'/shared/records/query?'.http_build_query([
            'remapEnums' => 'true',
            'publicAccessAuthToken' => $share['anonymousPublicAccess']['token'],
        ]);

        $records = [];
        $start = 0;

        do {
            $response = $this->post($url, [
                'query' => [
                    'recordType' => 'CPLAssetAndMasterByAddedDate',
                    'filterBy' => [
                        ['fieldName' => 'direction', 'comparator' => 'EQUALS', 'fieldValue' => ['value' => 'ASCENDING', 'type' => 'STRING']],
                        ['fieldName' => 'startRank', 'comparator' => 'EQUALS', 'fieldValue' => ['value' => $start, 'type' => 'INT64']],
                    ],
                ],
                'zoneID' => $share['zoneID'],
                'resultsLimit' => 200,
            ]);

            $page = $response->json('records') ?? [];

            $assets = collect($page)->where('recordType', 'CPLAsset')->count();

            $records = [...$records, ...$page];

            $start += $assets;
        } while ($assets > 0 && $response->json('continuationMarker') !== null);

        return $records;
    }

    /**
     * Null for a video, a hidden or deleted photo, or a photo without a medium JPEG.
     *
     * @param  array<string, mixed>  $asset
     * @param  ?array<string, mixed>  $master
     */
    protected function photo(array $asset, ?array $master): ?AlbumPhoto
    {
        $fields = $asset['fields'] ?? [];
        $jpeg = $master['fields']['resJPEGMedRes']['value'] ?? null;

        if (! isset($jpeg['downloadURL'], $jpeg['fileChecksum'])) {
            return null;
        }

        if (($asset['deleted'] ?? false) || ($fields['isHidden']['value'] ?? 0) !== 0 || ($fields['trashReason']['value'] ?? 0) !== 0) {
            return null;
        }

        if (($master['fields']['dataClassType']['value'] ?? 1) !== 1 || ($fields['duration']['value'] ?? 0) > 0) {
            return null;
        }

        $takenAt = $fields['assetDate']['value'] ?? $master['fields']['originalCreationDate']['value'] ?? null;

        return new AlbumPhoto(
            id: $asset['recordName'],
            fingerprint: $master['recordName'],
            checksum: $jpeg['fileChecksum'],
            url: $jpeg['downloadURL'],
            bytes: (int) ($jpeg['size'] ?? 0),
            takenAt: is_int($takenAt) ? CarbonImmutable::createFromTimestampMsUTC($takenAt) : null,
        );
    }

    /**
     * CloudKit wants the JSON body as `text/plain`.
     *
     * @param  array<string, mixed>  $body
     */
    protected function post(string $url, array $body): Response
    {
        try {
            $response = Http::withBody(json_encode($body), 'text/plain')->connectTimeout(10)->timeout(30)->post($url);
        } catch (ConnectionException) {
            throw new PhotosException('iCloud cannot be reached.');
        }

        if ($response->failed()) {
            throw new PhotosException("iCloud answered HTTP {$response->status()}".($response->json('serverErrorCode') === null ? '' : " ({$response->json('serverErrorCode')})").'.');
        }

        return $response;
    }
}
