<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('hides a photo from the frame, shows it again and returns to it on the photo page', function () {
    [$photo] = storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 1);

    $this->post(route('preview.hiddenPhotos.store', $photo))
        ->assertRedirect(route('preview.photos.index')."#photo-{$photo->id}");

    expect($photo->fresh()->hidden)->toBeTrue();

    $this->delete(route('preview.hiddenPhotos.destroy', $photo))->assertRedirect();

    expect($photo->fresh()->hidden)->toBeFalse();
});
