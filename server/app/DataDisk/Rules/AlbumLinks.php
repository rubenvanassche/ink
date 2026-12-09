<?php

namespace App\DataDisk\Rules;

use App\Photos\AlbumLink;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/*
 * The public links of the iCloud shared albums in `photos.albums`. A message never repeats a
 * link, because anyone with the link can see the photos and the messages show on every
 * preview page.
 */
class AlbumLinks implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $seen = [];

        foreach (array_values($value) as $index => $link) {
            $position = $index + 1;

            if (! is_string($link) || trim($link) === '') {
                $fail("Item {$position} of {$attribute} must be the link of a shared album.");

                continue;
            }

            if (AlbumLink::isClassic($link)) {
                $fail("Item {$position} of {$attribute} is an old style shared album link (www.icloud.com/sharedalbum/). Copy the link again in the Photos app (Share album, Copy link); it starts with https://photos.icloud.com/shared/album/.");

                continue;
            }

            if (! AlbumLink::isValid($link)) {
                $fail("Item {$position} of {$attribute} is not the link of a shared album. It must look like https://photos.icloud.com/shared/album/ followed by the code of the album.");

                continue;
            }

            $key = AlbumLink::key($link);

            if (isset($seen[$key])) {
                $fail("Item {$position} of {$attribute} is the same album as item {$seen[$key]}.");

                continue;
            }

            $seen[$key] = $position;
        }
    }
}
