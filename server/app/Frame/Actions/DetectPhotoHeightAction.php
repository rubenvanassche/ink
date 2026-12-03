<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkMap;

class DetectPhotoHeightAction
{
    public function execute(InkMap $interface): int
    {
        $rows = 0;

        while ($rows < $interface->height && $interface->pixels[$rows * $interface->width] === "\xFF") {
            $rows++;
        }

        return $rows;
    }
}
