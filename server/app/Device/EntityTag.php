<?php

namespace App\Device;

class EntityTag
{
    /*
     * A device sends back the ETag exactly as it got it, quotes included. A value without
     * quotes or with a weak prefix matches too.
     */
    public static function matches(?string $ifNoneMatch, string $etag): bool
    {
        if ($ifNoneMatch === null) {
            return false;
        }

        $sent = trim(preg_replace('/^W\//', '', trim($ifNoneMatch)), '"');

        return $sent === trim($etag, '"');
    }
}
