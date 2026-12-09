<?php

namespace App\Contacts;

use SensitiveParameter;

/*
 * One iCloud account from the environment: its number (ICLOUD_<number>_USERNAME), its Apple ID
 * and its app-specific password. Neither of the last two ever appears in a message, a log
 * line or the database.
 */
class ICloudAccount
{
    public function __construct(
        public int $number,
        #[SensitiveParameter] public ?string $username,
        #[SensitiveParameter] public ?string $appPassword,
    ) {}

    /** @return array<int, self> */
    public static function all(): array
    {
        return array_map(
            fn (array $account) => new self($account['number'], $account['username'], $account['app_password']),
            config('services.icloud.accounts'),
        );
    }

    /** @return array<int, int> */
    public static function numbers(): array
    {
        return array_map(fn (self $account) => $account->number, self::all());
    }

    public function name(): string
    {
        return "account {$this->number}";
    }

    public function usernameHash(): string
    {
        return hash('sha256', mb_strtolower(trim((string) $this->username)));
    }

    /** @return array<int, string> the variables of this account that are not set */
    public function missingVariables(): array
    {
        return array_values(array_filter([
            blank($this->username) ? "ICLOUD_{$this->number}_USERNAME" : null,
            blank($this->appPassword) ? "ICLOUD_{$this->number}_APP_PASSWORD" : null,
        ]));
    }

    public function __debugInfo(): array
    {
        return ['number' => $this->number];
    }
}
