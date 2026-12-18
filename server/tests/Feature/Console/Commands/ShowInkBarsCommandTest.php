<?php

use App\Frame\Inks\Ink;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    fakeFramesDisk();
});

it('writes six equal ink bars as the frame of the next slot', function () {
    $this->travelTo(brussels('2026-12-04 14:20:00'));

    Storage::disk('frames')->put('device/2026-12-04/1500/snapshot.json', '{}');

    $this->artisan('show-ink-bars')
        ->expectsOutputToContain('Writing the ink bars as the frame of slot 2026-12-04 15:00...')
        ->assertSuccessful();

    $bytes = Storage::disk('frames')->get('device/2026-12-04/1500/frame.bin');

    $bar = fn (Ink $ink) => chr(($ink->code() << 4) | $ink->code());

    expect(strlen($bytes))->toBe(960_000)
        ->and(Storage::disk('frames')->exists('device/2026-12-04/1500/snapshot.json'))->toBeFalse()
        ->and(substr($bytes, 0, 600))->toBe(collect(Ink::cases())->map(fn (Ink $ink) => str_repeat($bar($ink), 100))->implode(''))
        ->and(substr($bytes, 959_400))->toBe(substr($bytes, 0, 600));
});
