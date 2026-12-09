<?php

use App\Models\HiddenPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('hides a photo from the frame and returns to it on the photo page', function () {
    $this->post(route('preview.hiddenPhotos.store'), ['key' => 'album:fingerprint-1'])
        ->assertRedirect(route('preview.photos.index').'#photo-'.substr(md5('album:fingerprint-1'), 0, 12));

    $this->post(route('preview.hiddenPhotos.store'), ['key' => 'album:fingerprint-1']);

    expect(HiddenPhoto::query()->pluck('key')->all())->toBe(['album:fingerprint-1']);
});

it('shows a hidden photo again', function () {
    HiddenPhoto::query()->create(['key' => 'album:fingerprint-1', 'hidden_at' => now()]);
    HiddenPhoto::query()->create(['key' => 'album:fingerprint-2', 'hidden_at' => now()]);

    $this->delete(route('preview.hiddenPhotos.destroy'), ['key' => 'album:fingerprint-1'])->assertRedirect();

    expect(HiddenPhoto::query()->pluck('key')->all())->toBe(['album:fingerprint-2']);
});

it('needs the key of a photo', function () {
    $this->post(route('preview.hiddenPhotos.store'))->assertSessionHasErrors('key');
});
