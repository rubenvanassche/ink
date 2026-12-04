<?php

namespace App\Device;

class FrameContent
{
    public function __construct(
        public string $scenario,
        public string $photo,
    ) {}
}
