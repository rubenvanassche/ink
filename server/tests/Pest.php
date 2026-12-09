<?php

use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\ConfigFile;
use App\Frame\Data\DayWeatherData;
use App\Frame\Data\FrameData;
use App\Frame\Rendering\RenderedFrame;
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

/*
 * The six design frames as fake data, in tests/Fixtures/scenarios. A scenario may carry the
 * forecast it stands for (`weather`), for the date card rules.
 */
function scenario(string $slug): FrameData
{
    return FrameData::from(scenarioJson($slug));
}

/** @return array<int, string> */
function scenarioSlugs(): array
{
    return array_map(fn (string $path) => pathinfo($path, PATHINFO_FILENAME), glob(__DIR__.'/Fixtures/scenarios/*.json'));
}

function scenarioWeather(string $slug): ?DayWeatherData
{
    $weather = scenarioJson($slug)['weather'] ?? null;

    return $weather === null ? null : DayWeatherData::from($weather);
}

/** @return array<string, mixed> */
function scenarioJson(string $slug): array
{
    return json_decode(file_get_contents(__DIR__."/Fixtures/scenarios/{$slug}.json"), true, flags: JSON_THROW_ON_ERROR);
}

/*
 * The frame page Chrome renders, for a scenario stored as the snapshot of a render folder.
 *
 * @param  array<string, string>  $query
 */
function frameUrl(FrameData|string $frame, array $query = []): string
{
    $frame = is_string($frame) ? scenario($frame) : $frame;

    (new RenderedFrame("scenarios/{$frame->slug}"))->writeSnapshot($frame);

    return route('snapshots.show', ['path' => "scenarios/{$frame->slug}", ...$query]);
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

/*
 * Writes config.yaml and applies it, as the start of a request or a command would.
 */
function writeConfigFile(string $yaml): ConfigFile
{
    $path = config('frame.data_path').'/config.yaml';

    File::ensureDirectoryExists(dirname($path));
    File::put($path, $yaml);

    return tap(app(ApplyConfigFileAction::class)->execute(), fn (ConfigFile $configFile) => app()->instance(ConfigFile::class, $configFile));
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
    $parts = array_map(intval(...), explode('-', $date));

    return ContactBirthday::query()->create([
        'account' => $account,
        'first_name' => $firstName ?? explode(' ', $fullName)[0],
        'full_name' => $fullName,
        'month' => $parts[count($parts) - 2],
        'day' => $parts[count($parts) - 1],
        'year' => count($parts) === 3 ? $parts[0] : null,
        'family' => $family,
    ]);
}

/*
 * A config.yaml with these shared albums (invented link codes).
 */
function configureAlbums(string ...$codes): void
{
    $links = array_map(fn (string $code) => "    - https://photos.icloud.com/shared/album/{$code}", $codes);

    writeConfigFile($codes === [] ? "photos:\n  albums: []\n" : "photos:\n  albums:\n".implode("\n", $links)."\n");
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

        Storage::disk('photos')->put($file, $picture === null ? 'jpeg' : File::get(resource_path("scenarios/photos/{$picture}")));

        return Photo::query()->updateOrCreate(['photo_album_id' => $album->id, 'asset_id' => "asset-{$number}"], [
            'fingerprint' => "fingerprint-{$number}",
            'file' => $file,
            'checksum' => "checksum-{$number}",
            'width' => $width,
            'height' => $height,
            'taken_at' => now()->subDays(10 - $number),
        ]);
    }, range(1, $count));
}
