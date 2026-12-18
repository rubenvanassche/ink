<?php

use App\Frame\Actions\ComposeFrameAction;
use App\Frame\Inks\InkMap;

it('shows the photo through transparent interface pixels', function () {
    $interface = new InkMap(4, 3, "\xFF\x01\xFF\xFF"."\xFF\xFF\x02\xFF"."\x00\x00\x00\x00");
    $photo = new InkMap(4, 2, "\x03\x03\x03\x03"."\x04\x04\x04\x04");

    $frame = app(ComposeFrameAction::class)->execute($interface, $photo);

    expect($frame->width)->toBe(4)
        ->and($frame->height)->toBe(3)
        ->and(bin2hex($frame->pixels))->toBe('03010303'.'04040204'.'00000000');
});

it('fills transparent pixels outside the photo with white', function () {
    $interface = new InkMap(4, 2, "\xFF\xFF\xFF\xFF"."\xFF\x01\xFF\x01");
    $photo = new InkMap(2, 1, "\x05\x05");

    $frame = app(ComposeFrameAction::class)->execute($interface, $photo);

    expect(bin2hex($frame->pixels))->toBe('05050000'.'00010001');
});
