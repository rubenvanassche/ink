<?php

namespace App\Contacts;

use RuntimeException;

/*
 * A failure of a contacts sync, with a message the owner can act on and never the Apple ID or
 * the password.
 */
class ContactsException extends RuntimeException {}
