<?php

use App\Frame\Actions\RenderCatalogueAction;
use App\Frame\Actions\RenderFrameAction;
use App\Frame\Actions\RenderPhotoSampleAction;
use App\Frame\Rendering\RenderedFrame;
use App\Models\ContactAccount;
use App\Models\ContactBirthday;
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
