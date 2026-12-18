<?php

namespace App\Photos;

use RuntimeException;

/*
 * A failure of reading a shared album, with a message the owner can act on and never the link.
 */
class PhotosException extends RuntimeException {}
