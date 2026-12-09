<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * The CloudKit web services behind public iCloud shared album links, for tests, in the shapes
 * measured on a real album in December 2026 (App\Photos\ICloudSharedAlbum): the resolve of
 * the link code, the count, the listing of CPLAsset and CPLMaster records with paging by
 * startRank, and the downloads. Every code, id, checksum and photo is invented. The answers
 * insist on `Content-Type: text/plain` and the anonymous token, as the real service does.
 */
class FakeICloudAlbum
{
    /** @var array<string, array{name: string, photos: array<int, array<string, mixed>>}> by link code */
    public array $albums = [];

    /** @var array<string, array<string, mixed>> by link code: resolve, query, count, download (HTTP status), empty (true) */
    public array $fail = [];

    /** At most this many photos per page, so paging shows with a few photos. */
    public int $pageSize = 3;

    /** @var array<int, string> every request, as `step code` */
    public array $asked = [];

    public static function link(string $code): string
    {
        return "https://photos.icloud.com/shared/album/{$code}";
    }

    /**
     * A photo of an album. `kind` is `heic` (an iPhone photo, served as a JPEG of 2048 pixels
     * on the long side), `jpeg` (served as the original), `video` or `live` (a HEIC photo with
     * a video next to it).
     *
     * @return array<string, mixed>
     */
    public static function photo(string $id, string $kind = 'heic', ?string $fingerprint = null, int $width = 48, int $height = 64, int $orientation = 1, string $version = '1', int $takenAt = 1_790_000_000_000): array
    {
        return [
            'id' => $id,
            'kind' => $kind,
            'fingerprint' => $fingerprint ?? 'AF'.strtoupper(substr(md5($id), 0, 26)),
            'width' => $width,
            'height' => $height,
            'orientation' => $orientation,
            'version' => $version,
            'takenAt' => $takenAt,
            'hidden' => false,
        ];
    }

    /** @param array<int, array<string, mixed>> $photos */
    public function album(string $code, string $name, array $photos): self
    {
        $this->albums[$code] = ['name' => $name, 'photos' => $photos];

        return $this;
    }

    public function fake(): self
    {
        Http::fake(fn (Request $request) => $this->answer($request));

        return $this;
    }

    public function downloads(): int
    {
        return collect($this->asked)->filter(fn (string $step) => str_starts_with($step, 'download'))->count();
    }

    /** The JPEG a download answers with, the same bytes every time for the same photo. */
    public static function jpeg(array $photo, string $rendition): string
    {
        $image = imagecreatetruecolor($photo['width'], $photo['height']);

        $seed = crc32("{$photo['id']}-{$photo['version']}-{$rendition}");

        imagefill($image, 0, 0, imagecolorallocate($image, $seed & 0xFF, ($seed >> 8) & 0xFF, ($seed >> 16) & 0xFF));

        ob_start();
        imagejpeg($image, null, 80);

        return (string) ob_get_clean();
    }

    protected function answer(Request $request): mixed
    {
        $url = $request->url();
        $body = json_decode($request->body(), true) ?? [];

        if (str_starts_with($url, 'https://ckdatabasews.icloud.com/database/1/com.apple.photos.cloud/production/public/records/resolve')) {
            return $this->resolve($body['shortGUIDs'][0]['value'] ?? '');
        }

        if (str_starts_with($url, 'https://p42-ckdatabasews.icloud.com/database/1/com.apple.photos.cloud/production/shared/records/query')) {
            return $this->query($request, $body);
        }

        if (str_starts_with($url, 'https://cvws.icloud-content.com/B/')) {
            return $this->download($url);
        }

        $this->asked[] = "unknown {$url}";

        return Http::response('', 404);
    }

    protected function resolve(string $code): mixed
    {
        $this->asked[] = "resolve {$code}";

        if (isset($this->fail[$code]['resolve'])) {
            return Http::response(['uuid' => 'invented', 'serverErrorCode' => 'INTERNAL_ERROR', 'reason' => 'Internal error'], $this->fail[$code]['resolve']);
        }

        if (! isset($this->albums[$code])) {
            return Http::response(['results' => [[
                'shortGUID' => ['value' => $code, 'shouldFetchRootRecord' => true],
                'reason' => 'Cannot resolve shortGUID',
                'serverErrorCode' => 'NOT_FOUND',
                'minimallyResolved' => false,
                'requireAppleLogin' => false,
            ]]]);
        }

        return Http::response(['results' => [[
            'shortGUID' => ['value' => $code, 'shouldFetchRootRecord' => true],
            'containerIdentifier' => 'com.apple.photos.cloud',
            'environment' => 'production',
            'databaseScope' => 'SHARED',
            'zoneID' => $this->zone($code),
            'share' => [
                'recordName' => 'cloudkit.zoneshare',
                'recordType' => 'cloudkit.share',
                'fields' => [
                    'cloudkit.title' => ['value' => $this->albums[$code]['name'], 'type' => 'STRING'],
                    'cloudkit.type' => ['value' => 'photos_sharedcollections', 'type' => 'STRING'],
                ],
                'publicPermission' => 'READ_WRITE',
                'publicAnonymousAccess' => true,
            ],
            'anonymousPublicAccess' => [
                'token' => "anonymous-token-{$code}",
                'tokenTTL' => 1_200_000,
                'databasePartition' => 'https://p42-ckdatabasews.icloud.com:443',
                'resolvedPartitionNumber' => 42,
            ],
            'minimallyResolved' => false,
            'requireAppleLogin' => false,
        ]]]);
    }

    /** @param array<string, mixed> $body */
    protected function query(Request $request, array $body): mixed
    {
        $code = substr($body['zoneID']['zoneName'] ?? '', strlen('SharedCollection-'));

        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        if ($request->header('Content-Type')[0] !== 'text/plain' || ($query['publicAccessAuthToken'] ?? null) !== "anonymous-token-{$code}") {
            $this->asked[] = "refused {$code}";

            return Http::response(['uuid' => 'invented', 'serverErrorCode' => 'AUTHENTICATION_FAILED', 'reason' => 'Unauthenticated access not allowed'], 401);
        }

        $type = $body['query']['recordType'];

        if ($type === 'HyperionIndexCountLookup') {
            $this->asked[] = "count {$code}";

            return Http::response([
                'records' => [[
                    'recordName' => 'CPLAssetByAddedDate',
                    'recordType' => 'IndexCountResult',
                    'fields' => ['itemCount' => ['value' => $this->fail[$code]['count'] ?? count($this->albums[$code]['photos']), 'type' => 'INT64']],
                ]],
                'syncToken' => 'invented-sync-token',
            ]);
        }

        $this->asked[] = "list {$code}";

        if (isset($this->fail[$code]['query'])) {
            return Http::response(['uuid' => 'invented', 'serverErrorCode' => 'INTERNAL_ERROR', 'reason' => 'Internal error'], $this->fail[$code]['query']);
        }

        $start = collect($body['query']['filterBy'])->firstWhere('fieldName', 'startRank')['fieldValue']['value'];
        $limit = min(intdiv($body['resultsLimit'], 2), $this->pageSize);

        $photos = ($this->fail[$code]['empty'] ?? false) ? [] : $this->albums[$code]['photos'];

        $page = array_slice($photos, $start, $limit);

        return Http::response([
            'records' => [
                ...array_map(fn (array $photo) => $this->master($code, $photo), $page),
                ...array_map(fn (array $photo) => $this->asset($code, $photo), $page),
            ],
            ...($start + $limit < count($photos) ? ['continuationMarker' => 'invented-marker'] : []),
            'syncToken' => 'invented-sync-token',
        ]);
    }

    protected function download(string $url): mixed
    {
        [$checksum] = explode('/', substr($url, strlen('https://cvws.icloud-content.com/B/')));

        foreach ($this->albums as $code => $album) {
            foreach ($album['photos'] as $photo) {
                foreach (['original', 'jpeg-medium'] as $rendition) {
                    if ($this->checksum($photo, $rendition) !== $checksum) {
                        continue;
                    }

                    $this->asked[] = "download {$code} {$photo['id']}";

                    if (isset($this->fail[$code]['download'])) {
                        return Http::response('', $this->fail[$code]['download']);
                    }

                    return Http::response(self::jpeg($photo, $rendition), 200, ['Content-Type' => 'image/jpeg']);
                }
            }
        }

        $this->asked[] = "download unknown {$checksum}";

        return Http::response('', 404);
    }

    /** @return array<string, mixed> */
    protected function zone(string $code): array
    {
        return ['zoneName' => "SharedCollection-{$code}", 'ownerRecordName' => '_invented', 'zoneType' => 'REGULAR_CUSTOM_ZONE'];
    }

    protected function checksum(array $photo, string $rendition): string
    {
        return 'A'.strtoupper(substr(md5("{$photo['id']}-{$photo['version']}-{$rendition}"), 0, 27));
    }

    /** @return array<string, mixed> */
    protected function resource(array $photo, string $rendition): array
    {
        $checksum = $this->checksum($photo, $rendition);

        return [
            'value' => [
                'fileChecksum' => $checksum,
                'size' => strlen(self::jpeg($photo, $rendition)),
                'wrappingKey' => 'invented==',
                'referenceChecksum' => 'invented',
                'downloadURL' => "https://cvws.icloud-content.com/B/{$checksum}/\${f}?o=invented&v=1&x=3&e=1790000900",
            ],
            'type' => 'ASSETID',
        ];
    }

    /** @return array<string, mixed> */
    protected function master(string $code, array $photo): array
    {
        $isVideo = $photo['kind'] === 'video';
        $original = $photo['kind'] === 'jpeg' ? 'public.jpeg' : ($isVideo ? 'com.apple.quicktime-movie' : 'public.heic');

        $fields = [
            'dataClassType' => ['value' => $isVideo ? 2 : 1, 'type' => 'INT64'],
            'itemType' => ['value' => $original, 'type' => 'STRING'],
            'filenameEnc' => ['value' => base64_encode('IMG_0001.HEIC'), 'type' => 'ENCRYPTED_BYTES'],
            'originalCreationDate' => ['value' => $photo['takenAt'], 'type' => 'TIMESTAMP'],
            'originalOrientation' => ['value' => $photo['orientation'], 'type' => 'INT64'],
            'resOriginalFileType' => ['value' => $original, 'type' => 'STRING'],
            'resOriginalWidth' => ['value' => $photo['width'], 'type' => 'INT64'],
            'resOriginalHeight' => ['value' => $photo['height'], 'type' => 'INT64'],
            'resOriginalRes' => $this->resource($photo, 'original'),
            'resJPEGMedFileType' => ['value' => 'public.jpeg', 'type' => 'STRING'],
            'resJPEGMedWidth' => ['value' => $photo['width'], 'type' => 'INT64'],
            'resJPEGMedHeight' => ['value' => $photo['height'], 'type' => 'INT64'],
            'resJPEGMedRes' => $this->resource($photo, 'jpeg-medium'),
        ];

        if ($photo['kind'] === 'live') {
            $fields['resOriginalVidComplFileType'] = ['value' => 'com.apple.quicktime-movie', 'type' => 'STRING'];
            $fields['resOriginalVidComplRes'] = $this->resource($photo, 'video');
        }

        return [
            'recordName' => $photo['fingerprint'],
            'recordType' => 'CPLMaster',
            'fields' => $fields,
            'pluginFields' => [],
            'recordChangeTag' => '1',
            'deleted' => false,
            'zoneID' => $this->zone($code),
        ];
    }

    /** @return array<string, mixed> */
    protected function asset(string $code, array $photo): array
    {
        return [
            'recordName' => $photo['id'],
            'recordType' => 'CPLAsset',
            'fields' => [
                'masterRef' => ['value' => ['recordName' => $photo['fingerprint'], 'action' => 'DELETE_SELF', 'zoneID' => $this->zone($code)], 'type' => 'REFERENCE'],
                'assetDate' => ['value' => $photo['takenAt'], 'type' => 'TIMESTAMP'],
                'addedDate' => ['value' => 1_796_000_000_000, 'type' => 'TIMESTAMP'],
                'duration' => ['value' => $photo['kind'] === 'video' ? 12 : 0, 'type' => 'INT64'],
                'isHidden' => ['value' => $photo['hidden'] ? 1 : 0, 'type' => 'INT64'],
                'trashReason' => ['value' => 0, 'type' => 'INT64'],
                'orientation' => ['value' => $photo['orientation'], 'type' => 'INT64'],
                ...($photo['kind'] === 'live' ? ['vidComplDurValue' => ['value' => 2_900_000_000, 'type' => 'INT64']] : []),
            ],
            'pluginFields' => [],
            'recordChangeTag' => '1',
            'deleted' => false,
            'zoneID' => $this->zone($code),
        ];
    }
}
