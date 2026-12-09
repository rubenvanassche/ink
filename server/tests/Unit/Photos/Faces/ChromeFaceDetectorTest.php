<?php

use App\Frame\Rendering\Chrome;
use App\Photos\Faces\ChromeFaceDetector;
use App\Photos\Faces\Face;
use Spatie\Browsershot\Browsershot;

beforeEach(function () {
    $this->browsershot = Mockery::mock(Browsershot::class);
    $this->browsershot->shouldReceive('timeout')->andReturnSelf();

    $this->chrome = Mockery::mock(Chrome::class);
    $this->chrome->shouldReceive('browsershot')->with('/face-detection', 800, 600)->andReturn($this->browsershot);
});

it('opens the face detection page once for a batch and reads the faces of each photo', function () {
    $this->browsershot->shouldReceive('evaluate')
        ->once()
        ->with(Mockery::on(fn (string $script) => str_contains($script, '["/scenario-photos/a.jpg","/album-photos/k/b.jpg"]')))
        ->andReturn(json_encode([
            ['width' => 1536, 'height' => 2048, 'faces' => [['x' => 0.4, 'y' => 0.3, 'width' => 0.1, 'height' => 0.075, 'score' => 0.88]], 'ms' => 640],
            ['error' => 'EncodingError: The source image cannot be decoded.'],
        ]));

    $found = (new ChromeFaceDetector($this->chrome))->detect([
        'a.jpg' => '/scenario-photos/a.jpg',
        'album/k/b.jpg' => '/album-photos/k/b.jpg',
    ]);

    expect($found['a.jpg']->faces)->toEqual([new Face(0.4, 0.3, 0.1, 0.075, 0.88)])
        ->and([$found['a.jpg']->width, $found['a.jpg']->height, $found['a.jpg']->milliseconds])->toBe([1536, 2048, 640])
        ->and($found['a.jpg']->error)->toBeNull()
        ->and($found['album/k/b.jpg']->error)->toBe('EncodingError: The source image cannot be decoded.');
});

it('gives an error for a photo Chrome did not answer and for an answer of another shape', function () {
    $this->browsershot->shouldReceive('evaluate')->andReturn(json_encode([['width' => 10]]));

    $found = (new ChromeFaceDetector($this->chrome))->detect(['a.jpg' => '/a.jpg', 'b.jpg' => '/b.jpg']);

    expect($found['a.jpg']->error)->toStartWith('Unexpected answer')
        ->and($found['b.jpg']->error)->toBe('Chrome gave no answer for this photo.');
});

it('names the MediaPipe version that package.json installs', function () {
    $installed = json_decode(file_get_contents(base_path('package.json')), true)['dependencies']['@mediapipe/tasks-vision'];

    expect((new ChromeFaceDetector($this->chrome))->version())->toContain("mediapipe-tasks-vision-{$installed} ");
});
