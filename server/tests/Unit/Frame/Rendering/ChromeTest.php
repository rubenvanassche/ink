<?php

use App\Frame\Rendering\Chrome;

function chromeThatSaves(array $alphas): Chrome
{
    return new class($alphas) extends Chrome
    {
        public int $saves = 0;

        public function __construct(public array $alphas) {}

        protected function save(string $path, string $pathAndQuery, int $width, int $height, bool $transparent, bool $fullPage): void
        {
            $image = imagecreatetruecolor($width, $height);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($image, 255, 255, 255, $this->alphas[$this->saves]));
            imagepng($image, $path);

            $this->saves++;
        }
    };
}

beforeEach(function () {
    $this->path = sys_get_temp_dir().'/familieframe-test-chrome-'.uniqid().'.png';
});

afterEach(function () {
    @unlink($this->path);
});

it('takes a transparent screenshot again when Chrome painted the default background', function () {
    $chrome = chromeThatSaves([0, 127]);

    $chrome->screenshot($this->path, '/frames/x', 40, 40, transparent: true);

    expect($chrome->saves)->toBe(2);
});

it('gives up after five attempts', function () {
    $chrome = chromeThatSaves([0, 0, 0, 0, 0, 127]);

    $chrome->screenshot($this->path, '/frames/x', 40, 40, transparent: true);

    expect($chrome->saves)->toBe(5);
});

it('takes an opaque screenshot once', function () {
    $chrome = chromeThatSaves([0]);

    $chrome->screenshot($this->path, '/frames/x', 40, 40);

    expect($chrome->saves)->toBe(1);
});

it('makes the window as tall as the page for a full page screenshot, so fixed mix tiles below the first window still paint', function () {
    $command = (new Chrome)->browsershot('/catalogue', 1840, 1600, fullPage: true)->createScreenshotCommand('/tmp/x.png');

    expect($command['options']['fullPage'])->toBeTrue()
        ->and($command['options']['captureBeyondViewport'])->toBeFalse();

    $command = (new Chrome)->browsershot('/frames/x', 1200, 1600)->createScreenshotCommand('/tmp/x.png');

    expect($command['options'])->not->toHaveKey('fullPage')
        ->and($command['options'])->not->toHaveKey('captureBeyondViewport');
});
