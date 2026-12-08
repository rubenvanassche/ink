<?php

namespace App\Tesserae;

use App\Frame\Rendering\RenderedFrame;
use App\Tesserae\Enums\FrameAnswer;
use Carbon\CarbonImmutable;

class TesseraeFrame
{
    public function __construct(
        public int $status,
        public FrameAnswer $answer,
        public RenderedFrame $frame,
        public ?CarbonImmutable $slot = null,
        public ?string $renderId = null,
        public bool $renderedOnRequest = false,
    ) {}

    public function etag(): ?string
    {
        return $this->renderId === null ? null : "\"{$this->renderId}\"";
    }
}
