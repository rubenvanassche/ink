<?php

namespace App\Contacts;

use RuntimeException;

/*
 * Every failure of a sync of the iCloud contacts, with a message the owner can act on. The
 * Apple ID and the password never appear in a message.
 */
class ContactsException extends RuntimeException
{
    public function __construct(string $message, public ?int $status = null)
    {
        parent::__construct($message);
    }

    /** @param array<int, string> $variables */
    public static function notConfigured(array $variables): self
    {
        $list = implode(' and ', $variables);

        return new self("{$list} ".(count($variables) === 1 ? 'is' : 'are').' not set. Add '.(count($variables) === 1 ? 'it' : 'them').' to the environment of the web and scheduler services.');
    }

    public static function passwordRefused(int $number): self
    {
        return new self("iCloud refused the app-specific password (HTTP 401). It may have been revoked, or the Apple ID is wrong. Make a new app-specific password at account.apple.com and set ICLOUD_{$number}_APP_PASSWORD.", 401);
    }

    public static function unreachable(string $host, string $reason): self
    {
        return new self("iCloud contacts at {$host} cannot be reached: {$reason}");
    }

    public static function failed(string $what, int $status): self
    {
        return new self("iCloud answered HTTP {$status} when asked for {$what}.", $status);
    }

    public static function unexpectedAnswer(string $what, string $problem): self
    {
        return new self("iCloud gave an unexpected answer for {$what}: {$problem}");
    }

    public static function foreignHost(string $host): self
    {
        return new self("iCloud pointed to the host {$host}, which is not an iCloud host. The password is never sent there.");
    }

    public static function listsMissing(): self
    {
        return new self('Set contacts.list (and contacts.family_list) in config.yaml to the names of the lists in Contacts.');
    }

    /** @param array<int, string> $names */
    public static function listsNotFound(array $names): self
    {
        $quoted = implode(' and ', array_map(fn (string $name) => "\"{$name}\"", $names));

        return new self("This account has no list named {$quoted}. Check the names under contacts: in config.yaml against the lists in Contacts.");
    }
}
