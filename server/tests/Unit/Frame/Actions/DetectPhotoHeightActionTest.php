<?php

use App\Frame\Actions\DetectPhotoHeightAction;
use App\Frame\Inks\InkMap;

it('counts the transparent rows at the left edge', function () {
    $interface = new InkMap(3, 5, "\xFF\x01\x01"."\xFF\xFF\xFF"."\xFF\x00\x00"."\x00\xFF\xFF"."\xFF\xFF\xFF");

    expect(app(DetectPhotoHeightAction::class)->execute($interface))->toBe(3);
});

it('returns zero without a photo area', function () {
    expect(app(DetectPhotoHeightAction::class)->execute(new InkMap(2, 2, "\x00\xFF\xFF\xFF")))->toBe(0);
});

it('returns the full height for a fully transparent layer', function () {
    expect(app(DetectPhotoHeightAction::class)->execute(new InkMap(2, 2, "\xFF\xFF\xFF\xFF")))->toBe(2);
});
