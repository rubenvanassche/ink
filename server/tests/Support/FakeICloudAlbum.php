<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * The CloudKit web services behind public iCloud shared album links, for tests, in the shapes
 * measured on a real album (App\Photos\ICloudSharedAlbum): the resolve of the link code, the
 * listing of CPLAsset and CPLMaster records with paging by startRank, and the downloads of
 * the medium JPEGs. Every code, id and photo is invented.
 */
class FakeICloudAlbum
{
    /** @var array<string, array{name: string, photos: array<int, array<string, mixed>>}> by link code */
    public array $albums = [];

    /** @var array<string, array<string, int|bool>> by link code: resolve or query (HTTP status), download (HTTP status), empty (true) */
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
     * A photo of an album; `version` changes its JPEG, as an edit does.
     *
     * @return array<string, mixed>
     */
    public static function photo(string $id, bool $video = false, ?string $fingerprint = null, int $width = 48, int $height = 64, string $version = '1'): array
    {
        return ['id' => $id, 'video' => $video, 'fingerprint' => $fingerprint ?? 'AF'.strtoupper(substr(md5($id), 0, 26)), 'width' => $width, 'height' => $height, 'version' => $version];
    }

    /** @param array<int, array<string, mixed>> $photos */
    public function album(string $code, string $name, array $photos): self
    {
        $this->albums[$code] = ['name' => $name, 'photos' => $photos];

        return $this;
    }

    public function fake(): self
    {
        Http::fake(fn (Request $request) => $this->answer($request, json_decode($request->body(), true) ?? []));

        return $this;
    }

    public function downloads(): int
    {
        return collect($this->asked)->filter(fn (string $step) => str_starts_with($step, 'download'))->count();
    }

    /** @param array<string, mixed> $photo */
    public static function jpeg(array $photo): string
    {
        $image = imagecreatetruecolor($photo['width'], $photo['height']);
        $seed = crc32("{$photo['id']}-{$photo['version']}");

        imagefill($image, 0, 0, imagecolorallocate($image, $seed & 0xFF, ($seed >> 8) & 0xFF, ($seed >> 16) & 0xFF));

        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    /** @param array<string, mixed> $body */
    protected function answer(Request $request, array $body): mixed
    {
        if (str_ends_with($request->url(), '/public/records/resolve')) {
            $code = $body['shortGUIDs'][0]['value'];

            $this->asked[] = "resolve {$code}";

            return match (true) {
                isset($this->fail[$code]['resolve']) => Http::response(['serverErrorCode' => 'INTERNAL_ERROR'], $this->fail[$code]['resolve']),
                ! isset($this->albums[$code]) => Http::response(['results' => [['serverErrorCode' => 'NOT_FOUND']]]),
                default => Http::response(['results' => [[
                    'zoneID' => ['zoneName' => "SharedCollection-{$code}"],
                    'share' => ['fields' => ['cloudkit.title' => ['value' => $this->albums[$code]['name']]]],
                    'anonymousPublicAccess' => ['token' => "token-{$code}", 'databasePartition' => 'https://p42-ckdatabasews.icloud.com:443'],
                ]]]),
            };
        }

        if (str_starts_with($request->url(), 'https://p42-ckdatabasews.icloud.com/')) {
            return $this->query($request, $body);
        }

        $checksum = explode('/', $request->url())[4];

        foreach ($this->albums as $code => $album) {
            foreach ($album['photos'] as $photo) {
                if ($this->checksum($photo) === $checksum) {
                    $this->asked[] = "download {$code} {$photo['id']}";

                    return Http::response(self::jpeg($photo), $this->fail[$code]['download'] ?? 200);
                }
            }
        }

        return Http::response('', 404);
    }

    /** @param array<string, mixed> $body */
    protected function query(Request $request, array $body): mixed
    {
        $code = substr($body['zoneID']['zoneName'], strlen('SharedCollection-'));

        $this->asked[] = "list {$code}";

        if ($request->header('Content-Type')[0] !== 'text/plain' || ! str_contains($request->url(), "publicAccessAuthToken=token-{$code}")) {
            return Http::response(['serverErrorCode' => 'AUTHENTICATION_FAILED'], 401);
        }

        if (isset($this->fail[$code]['query'])) {
            return Http::response(['serverErrorCode' => 'INTERNAL_ERROR'], $this->fail[$code]['query']);
        }

        $start = collect($body['query']['filterBy'])->firstWhere('fieldName', 'startRank')['fieldValue']['value'];
        $photos = ($this->fail[$code]['empty'] ?? false) ? [] : $this->albums[$code]['photos'];
        $page = array_slice($photos, $start, $this->pageSize);

        return Http::response([
            'records' => [
                ...array_map(fn (array $photo) => $this->master($photo), $page),
                ...array_map(fn (array $photo) => [
                    'recordName' => $photo['id'],
                    'recordType' => 'CPLAsset',
                    'fields' => [
                        'masterRef' => ['value' => ['recordName' => $photo['fingerprint']]],
                        'assetDate' => ['value' => 1_790_000_000_000],
                        'duration' => ['value' => $photo['video'] ? 12 : 0],
                        'isHidden' => ['value' => 0],
                    ],
                ], $page),
            ],
            ...($start + $this->pageSize < count($photos) ? ['continuationMarker' => 'more'] : []),
        ]);
    }

    /**
     * @param  array<string, mixed>  $photo
     * @return array<string, mixed>
     */
    protected function master(array $photo): array
    {
        return [
            'recordName' => $photo['fingerprint'],
            'recordType' => 'CPLMaster',
            'fields' => [
                'dataClassType' => ['value' => $photo['video'] ? 2 : 1],
                'resJPEGMedRes' => ['value' => [
                    'fileChecksum' => $this->checksum($photo),
                    'size' => strlen(self::jpeg($photo)),
                    'downloadURL' => "https://cvws.icloud-content.com/B/{$this->checksum($photo)}/\${f}?e=1790000900",
                ]],
            ],
        ];
    }

    /** @param array<string, mixed> $photo */
    protected function checksum(array $photo): string
    {
        return 'A'.strtoupper(substr(md5("{$photo['id']}-{$photo['version']}"), 0, 27));
    }
}
