<?php

use App\Frame\Rendering\Chrome;
use App\Photos\Faces\ChromeFaceDetector;
use App\Photos\Faces\Face;
use Spatie\Browsershot\Browsershot;

it('opens the face detection page once for a batch and reads the faces of each photo', function () {
    $browsershot = Mockery::mock(Browsershot::class);
    $browsershot->shouldReceive('timeout')->andReturnSelf();
    $browsershot->shouldReceive('evaluate')
        ->once()
        ->with(Mockery::on(fn (string $script) => str_contains($script, '["/scenario-photos/a.jpg","/album-photos/k/b.jpg","/c.jpg"]')))
        ->andReturn(json_encode([
            ['width' => 1536, 'height' => 2048, 'faces' => [['x' => 0.4, 'y' => 0.3, 'width' => 0.1, 'height' => 0.075, 'score' => 0.88]], 'ms' => 640],
            null,
        ]));

    $chrome = Mockery::mock(Chrome::class);
    $chrome->shouldReceive('browsershot')->with('/face-detection', 800, 600)->andReturn($browsershot);

    $found = (new ChromeFaceDetector($chrome))->detect([
        'a.jpg' => '/scenario-photos/a.jpg',
        'album/k/b.jpg' => '/album-photos/k/b.jpg',
        'c.jpg' => '/c.jpg',
    ]);

    expect($found)->toEqual([
        'a.jpg' => [new Face(0.4, 0.3, 0.1, 0.075, 0.88)],
        'album/k/b.jpg' => null,
        'c.jpg' => null,
    ]);
});
