<?php

namespace App\Console\Commands;

use App\Contacts\Actions\SyncContactsAction;
use App\Contacts\ContactsException;
use Illuminate\Console\Command;

class SyncContactsCommand extends Command
{
    protected $signature = 'sync-contacts';

    protected $description = 'Store the birthdays of the contacts in the lists of config.yaml, for every iCloud account in the environment.';

    public function handle(SyncContactsAction $syncContacts): int
    {
        $accounts = config('services.icloud.accounts');

        if ($accounts === []) {
            $this->comment('No iCloud account is set (ICLOUD_1_USERNAME and ICLOUD_1_APP_PASSWORD), so the birthdays come from config.yaml only.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($accounts as $account) {
            $this->info("Syncing account {$account['number']}...");

            try {
                $this->line("  Stored {$syncContacts->execute($account)} birthdays.");
            } catch (ContactsException $exception) {
                $failed++;

                $this->error("  {$exception->getMessage()} The stored birthdays stay.");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
