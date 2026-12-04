<?php

use App\DataDisk\Actions\PruneDataDiskAction;
use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->disk = Storage::disk('frames');

    foreach (['2026-11-05/1500', '2026-11-05/151234-button', '2026-11-06/0700', '2026-11-07/0700', '2026-12-04/1500'] as $frame) {
        $this->disk->put("device/{$frame}/frame.bin", 'frame');
        $this->disk->put("device/{$frame}/ink-adapted.png", 'png');
    }

    $this->disk->put('2027-02-07_1000_gewone-dag/default/frame.bin', 'scenario');
    $this->disk->put('catalogue/default/ink-adapted.png', 'catalogue');
    $this->disk->put('device/not-a-day/frame.bin', 'other');

    $this->before = brussels('2026-11-07 00:00');
});

function photoCacheEntry(string $name, string $lastUsed): string
{
    $path = Storage::disk('frames')->path("photo-cache/{$name}.bin");

    File::ensureDirectoryExists(dirname($path));
    File::put($path, 'pixels');
    touch($path, brussels($lastUsed)->getTimestamp());

    return $path;
}

it('deletes device frame folders of earlier days and keeps everything else', function () {
    $pruned = app(PruneDataDiskAction::class)->execute($this->before);

    expect($pruned->deviceFolders)->toBe(['device/2026-11-05', 'device/2026-11-06'])
        ->and($this->disk->directories('device'))->toEqualCanonicalizing(['device/2026-11-07', 'device/2026-12-04', 'device/not-a-day'])
        ->and($this->disk->exists('2027-02-07_1000_gewone-dag/default/frame.bin'))->toBeTrue()
        ->and($this->disk->exists('catalogue/default/ink-adapted.png'))->toBeTrue();
});

it('deletes device log rows from before the moment', function () {
    $old = DeviceRequest::factory()->create(['requested_at' => brussels('2026-11-06 23:59:59')->utc()]);
    $kept = DeviceRequest::factory()->create([
        'requested_at' => brussels('2026-11-07 00:00:00')->utc(),
        'previous_request_id' => $old->id,
    ]);

    $pruned = app(PruneDataDiskAction::class)->execute($this->before);

    expect($pruned->deviceRequests)->toBe(1)
        ->and(DeviceRequest::pluck('id')->all())->toBe([$kept->id])
        ->and($kept->fresh()->previous_request_id)->toBeNull();
});

it('deletes dithered photos that were not used since the moment', function () {
    $unused = photoCacheEntry('unused', '2026-11-01 12:00');
    $used = photoCacheEntry('used', '2026-11-20 12:00');

    $pruned = app(PruneDataDiskAction::class)->execute($this->before);

    expect($pruned->photoCacheFiles)->toBe(['photo-cache/unused.bin'])
        ->and(is_file($unused))->toBeFalse()
        ->and(is_file($used))->toBeTrue();
});

it('lists the same in a dry run and deletes nothing', function () {
    DeviceRequest::factory()->create(['requested_at' => brussels('2026-11-01 12:00')->utc()]);
    $unused = photoCacheEntry('unused', '2026-11-01 12:00');

    $pruned = app(PruneDataDiskAction::class)->execute($this->before, dryRun: true);

    expect($pruned->deviceFolders)->toBe(['device/2026-11-05', 'device/2026-11-06'])
        ->and($pruned->photoCacheFiles)->toBe(['photo-cache/unused.bin'])
        ->and($pruned->deviceRequests)->toBe(1)
        ->and($this->disk->directories('device'))->toHaveCount(5)
        ->and(is_file($unused))->toBeTrue()
        ->and(DeviceRequest::count())->toBe(1);
});

it('never follows a symbolic link out of the frames disk', function () {
    $outside = sys_get_temp_dir().'/familieframe-test-outside-'.Str::random(12);

    File::ensureDirectoryExists("{$outside}/old");
    File::put("{$outside}/old/keep.txt", 'keep');
    File::put("{$outside}/keep.bin", 'keep');
    touch("{$outside}/keep.bin", brussels('2026-01-01')->getTimestamp());

    symlink("{$outside}/old", $this->disk->path('device/2026-01-01'));
    File::ensureDirectoryExists($this->disk->path('photo-cache'));
    symlink("{$outside}/keep.bin", $this->disk->path('photo-cache/link.bin'));

    try {
        $pruned = app(PruneDataDiskAction::class)->execute($this->before);

        expect($pruned->deviceFolders)->not->toContain('device/2026-01-01')
            ->and($pruned->photoCacheFiles)->toBe([])
            ->and(File::get("{$outside}/old/keep.txt"))->toBe('keep')
            ->and(File::get("{$outside}/keep.bin"))->toBe('keep');
    } finally {
        File::deleteDirectory($outside);
    }
});

it('does nothing on an empty frames disk', function () {
    $this->disk->deleteDirectory('device');

    $pruned = app(PruneDataDiskAction::class)->execute($this->before);

    expect($pruned->deviceFolders)->toBe([])
        ->and($pruned->photoCacheFiles)->toBe([])
        ->and($pruned->deviceRequests)->toBe(0);
});
