<?php

use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\ConfigFileStatus;
use App\DataDisk\DataDisk;
use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Actions\RenderPhotoSampleAction;
use App\Frame\Rendering\RenderedFrame;
use App\Models\ContactAccount;
use App\Models\ContactBirthday;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Photos\AlbumLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

function fakeRenders(): void
{
    test()->mock(RenderFrameAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(fn (string $slug) => new RenderedFrame("{$slug}/default"));

    test()->mock(RenderCatalogueAction::class)
        ->shouldReceive('execute')
        ->andReturn(new RenderedFrame('catalogue/default'));

    test()->mock(RenderPhotoSampleAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(fn (string $photo) => new RenderedFrame("photos/{$photo}"));
}

function fakeFramesDisk(): void
{
    fakeDisk('frames');
}

/*
 * Storage::fake() uses one folder per disk name, which two test runs at the same time
 * (two agents, two terminals) share and empty under each other. Every test gets its own.
 */
function fakeDisk(string $disk): void
{
    $root = sys_get_temp_dir()."/familieframe-test-{$disk}-".Str::random(12);

    Storage::set($disk, Storage::createLocalDriver(['root' => $root, 'throw' => true]));

    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
}

function brussels(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'Europe/Brussels');
}

function storeDeviceFrame(RenderedFrame $frame, string $byte = "\x00"): string
{
    $bytes = str_repeat($byte, 960_000);

    Storage::disk('frames')->put("{$frame->directory}/frame.bin", $bytes);

    return '"'.hash('xxh128', $bytes).'"';
}

function writeConfigFile(string $yaml): string
{
    $path = config('frame.data_path').'/config.yaml';

    File::ensureDirectoryExists(dirname($path));
    File::put($path, $yaml);

    return $path;
}

/*
 * iCloud accounts with invented Apple IDs and passwords, as the environment would give them.
 */
function iCloudAccounts(int ...$numbers): void
{
    config(['services.icloud.accounts' => array_map(fn (int $number) => [
        'number' => $number,
        'username' => "person{$number}@example.com",
        'app_password' => "abcd-efgh-ijkl-mno{$number}",
    ], $numbers)]);
}

/*
 * A stored birthday of a contact of iCloud account `$account`, as a sync leaves it. `$date` is
 * `1950-01-20`, or `01-20` without the year.
 */
function storeContactBirthday(int $account, string $fullName, string $date, bool $family = false, ?string $firstName = null): ContactBirthday
{
    $model = ContactAccount::query()->firstOrCreate(['number' => $account], [
        'username_hash' => hash('sha256', "person{$account}@example.com"),
        'synced_at' => now(),
        'changed_at' => now(),
    ]);

    $parts = array_map(intval(...), explode('-', $date));

    return ContactBirthday::query()->create([
        'contact_account_id' => $model->id,
        'uid_hash' => hash('sha256', Str::random()),
        'first_name' => $firstName ?? explode(' ', $fullName)[0],
        'full_name' => $fullName,
        'month' => $parts[count($parts) - 2],
        'day' => $parts[count($parts) - 1],
        'year' => count($parts) === 3 ? $parts[0] : null,
        'family' => $family,
    ]);
}

/*
 * A config.yaml with these shared albums (invented link codes), applied as a command or a
 * request would apply it.
 */
function configureAlbums(string ...$codes): void
{
    $links = array_map(fn (string $code) => "    - https://photos.icloud.com/shared/album/{$code}", $codes);

    writeConfigFile($codes === [] ? "photos:\n  albums: []\n" : "photos:\n  albums:\n".implode("\n", $links)."\n");

    app()->instance(ConfigFileStatus::class, app(ApplyConfigFileAction::class)->execute());
}

/*
 * Synced photos of the album with this invented link code, as a sync leaves them: a row and a
 * file per photo (`photo-1.jpg`, ...), with fingerprint `fingerprint-1`, ... The files hold no
 * picture, unless `$picture` names a sample photo to copy. Calling it again with a higher
 * count adds photos.
 *
 * @return array<int, Photo>
 */
function storeAlbumPhotos(string $code, int $count, int $width = 2048, int $height = 1536, ?string $picture = null): array
{
    $album = PhotoAlbum::query()->firstOrCreate(['key' => AlbumLink::key("https://photos.icloud.com/shared/album/{$code}")], ['name' => 'Vakantie']);

    return array_map(function (int $number) use ($album, $width, $height, $picture) {
        $file = "{$album->key}/photo-{$number}.jpg";
        $path = DataDisk::fromConfig()->photosPath()."/{$file}";

        File::ensureDirectoryExists(dirname($path));

        $picture === null
            ? File::put($path, 'jpeg')
            : File::copy(resource_path("scenarios/photos/{$picture}"), $path);

        return Photo::query()->updateOrCreate(['photo_album_id' => $album->id, 'asset_id' => "asset-{$number}"], [
            'fingerprint' => "fingerprint-{$number}",
            'file' => $file,
            'rendition' => 'jpeg-medium',
            'checksum' => "checksum-{$number}",
            'width' => $width,
            'height' => $height,
            'bytes' => 4,
            'taken_at' => now()->subDays(10 - $number),
            'first_seen_at' => now(),
        ]);
    }, range(1, $count));
}
