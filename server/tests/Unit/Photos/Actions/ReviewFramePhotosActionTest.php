<?php

use App\Models\HiddenPhoto;
use App\Models\PhotoFaces;
use App\Models\PhotoShowing;
use App\Photos\Actions\ReviewFramePhotosAction;
use App\Photos\Crop\SkipReason;
use App\Photos\FramePhoto;
use App\Photos\FramePhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');
    storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 3, width: 1536, height: 2048);

    $this->photos = app(FramePhotos::class)->albumFramePhotos();
});

function storeFaces(FramePhoto $photo, array $faces, ?string $signature = null): void
{
    PhotoFaces::query()->create([
        'photo' => $photo->name,
        'file_signature' => $signature ?? $photo->signature(),
        'detector' => 'fake-detector-1',
        'faces' => $faces,
        'detected_at' => now(),
    ]);
}

it('judges a photo without faces as usable with the crop without faces', function () {
    $review = app(ReviewFramePhotosAction::class)->execute($this->photos)[0];

    expect($review->usable())->toBeTrue()
        ->and($review->faces)->toBeNull()
        ->and($review->crop->withFaces)->toBeFalse()
        ->and($review->lastShownAt)->toBeNull();
});

it('crops with the stored faces and skips a photo whose faces do not fit', function () {
    storeFaces($this->photos[0], [['x' => 0.4, 'y' => 0.3, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9]]);
    storeFaces($this->photos[1], [
        ['x' => 0.6, 'y' => 0.2, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
        ['x' => 0.2, 'y' => 0.7, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
    ]);

    [$first, $second] = app(ReviewFramePhotosAction::class)->execute($this->photos);

    expect($first->usable())->toBeTrue()
        ->and($first->crop->kept)->toBe([0])
        ->and($second->usable())->toBeFalse()
        ->and($second->crop->skipReason)->toBe(SkipReason::FacesTooFarApart);
});

it('ignores faces found in an earlier file of the photo', function () {
    storeFaces($this->photos[0], [['x' => 0.4, 'y' => 0.3, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9]], signature: '1-1');

    $review = app(ReviewFramePhotosAction::class)->execute($this->photos)[0];

    expect($review->faces)->toBeNull()
        ->and($review->stored)->not->toBeNull()
        ->and($review->crop->withFaces)->toBeFalse();
});

it('marks a hidden photo as not usable and gives the last time a device frame showed it', function () {
    HiddenPhoto::query()->create(['key' => 'album:fingerprint-2', 'hidden_at' => '2026-12-01 10:00:00']);

    PhotoShowing::query()->create(['slot' => 'slot:a', 'photo' => $this->photos[2]->name, 'photo_key' => 'album:fingerprint-3', 'round' => 0, 'shown_at' => '2026-12-03 08:00:00']);
    PhotoShowing::query()->create(['slot' => 'slot:b', 'photo' => $this->photos[2]->name, 'photo_key' => 'album:fingerprint-3', 'round' => 1, 'shown_at' => '2026-12-05 14:00:00']);

    [, $hidden, $shown] = app(ReviewFramePhotosAction::class)->execute($this->photos);

    expect($hidden->usable())->toBeFalse()
        ->and($hidden->hiddenAt->toIso8601String())->toBe('2026-12-01T10:00:00+00:00')
        ->and($shown->usable())->toBeTrue()
        ->and($shown->lastShownAt->toIso8601String())->toBe('2026-12-05T14:00:00+00:00');
});
